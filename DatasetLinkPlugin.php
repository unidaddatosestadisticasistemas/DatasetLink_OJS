<?php

/**
 * @file plugins/generic/datasetLink/DatasetLinkPlugin.php
 *
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class DatasetLinkPlugin
 *
 * @brief Registra los datasets de un artículo como metadato de la publicación,
 *   los muestra en la página del artículo y los expone como dc:relation en oai_dc.
 */

namespace APP\plugins\generic\datasetLink;

use APP\facades\Repo;
use PKP\components\forms\FieldTextarea;
use PKP\components\forms\FormComponent;
use PKP\components\forms\publication\Details;
use PKP\components\forms\publication\PKPMetadataForm;
use PKP\plugins\GenericPlugin;
use PKP\plugins\Hook;

class DatasetLinkPlugin extends GenericPlugin
{
    /** Nombre del metadato en la publicación (tabla publication_settings) */
    public const FIELD = 'datasetIds';

    /**
     * @copydoc Plugin::register()
     *
     * @param null|mixed $mainContextId
     */
    public function register($category, $path, $mainContextId = null)
    {
        $success = parent::register($category, $path, $mainContextId);
        if ($success && $this->getEnabled($mainContextId)) {
            Hook::add('Schema::get::publication', [$this, 'addToSchema']);
            Hook::add('Form::config::before', [$this, 'addToForm']);
            Hook::add('Publication::validate', [$this, 'validate']);
            Hook::add('Submission::validateSubmit', [$this, 'validateSubmission']);
            Hook::add('Publication::edit', [$this, 'normalize']);
            Hook::add('Template::SubmissionWizard::Section::Review::Details', [$this, 'showInSubmissionReview']);
            Hook::add('Templates::Article::Main', [$this, 'showInArticle']);
            Hook::add('Dc11SchemaArticleAdapter::extractMetadataFromDataObject', [$this, 'addToDublinCore']);
        }
        return $success;
    }

    /**
     * Plugin de sitio: el servicio OAI general (index/oai) no pertenece a
     * ninguna revista y solo carga los plugins habilitados para todo el sitio.
     */
    public function isSitePlugin()
    {
        return true;
    }

    public function getDisplayName()
    {
        return __('plugins.generic.datasetLink.displayName');
    }

    public function getDescription()
    {
        return __('plugins.generic.datasetLink.description');
    }

    /** Declara el metadato para que OJS lo guarde, lo lea y lo copie a nuevas versiones */
    public function addToSchema(string $hookName, array $args): bool
    {
        $schema = &$args[0];
        $schema->properties->{self::FIELD} = (object) [
            'type' => 'string',
            'apiSummary' => true,
            'validation' => ['nullable'],
        ];
        return Hook::CONTINUE;
    }

    /**
     * Agrega el campo al paso Detalles del envío, para la autoría, y a
     * Publicación > Metadatos, para el equipo editorial.
     */
    public function addToForm(string $hookName, FormComponent $form): bool
    {
        $isMetadata = $form instanceof PKPMetadataForm && $form->id === PKPMetadataForm::FORM_METADATA;
        $isSubmission = $form instanceof Details;
        if (!$isMetadata && !$isSubmission) {
            return Hook::CONTINUE;
        }

        $field = new FieldTextarea(self::FIELD, [
            'label' => __('plugins.generic.datasetLink.field.label'),
            'description' => $isSubmission
                ? __('plugins.generic.datasetLink.field.description.author')
                : __('plugins.generic.datasetLink.field.description'),
            'size' => 'small',
            'value' => $form->publication->getData(self::FIELD),
        ]);
        // El asistente de envío ya asignó sus campos a un grupo
        if ($form->groups) {
            $field->groupId = $form->groups[0]['id'];
        }
        $form->addField($field);
        return Hook::CONTINUE;
    }

    /** Muestra lo ingresado en el paso final de revisión del envío */
    public function showInSubmissionReview(string $hookName, array $args): bool
    {
        $templateMgr = $args[1];
        $output = &$args[2];

        // El paso se repite por idioma y este metadato no se traduce
        $submission = $templateMgr->getTemplateVars('submission');
        if ($templateMgr->getTemplateVars('localeKey') === $submission->getData('locale')) {
            $output .= $templateMgr->fetch($this->getTemplateResource('submissionReview.tpl'));
        }
        return Hook::CONTINUE;
    }

    /**
     * Rechaza el guardado si alguna línea no es un DOI ni una URL. Durante el
     * envío no lo hace: el asistente guarda borradores solo y mostraría un
     * error genérico. Ahí se revisa al enviar, en validateSubmission().
     */
    public function validate(string $hookName, array $args): bool
    {
        $errors = &$args[0];
        [, $publication, $props] = $args;
        if (empty($props[self::FIELD])) {
            return Hook::CONTINUE;
        }
        $submissionId = $publication?->getData('submissionId') ?? $props['submissionId'] ?? null;
        $submission = $submissionId ? Repo::submission()->get((int) $submissionId) : null;
        if (!$submission?->getData('submissionProgress')) {
            $this->addErrors($errors, $props[self::FIELD]);
        }
        return Hook::CONTINUE;
    }

    /** Revisa el campo cuando la autoría completa el envío */
    public function validateSubmission(string $hookName, array $args): bool
    {
        $errors = &$args[0];
        $this->addErrors($errors, $args[1]->getCurrentPublication()?->getData(self::FIELD));
        return Hook::CONTINUE;
    }

    /** Guarda los identificadores en un formato único, uno por línea */
    public function normalize(string $hookName, array $args): bool
    {
        [$newPublication, , $params] = $args;
        if (array_key_exists(self::FIELD, $params)) {
            // Solo un borrador de envío puede traer líneas no válidas; se conservan para corregirlas
            $ids = DatasetIdentifiers::parse($params[self::FIELD]);
            $newPublication->setData(self::FIELD, implode("\n", array_merge($ids['valid'], $ids['invalid'])) ?: null);
        }
        return Hook::CONTINUE;
    }

    /**
     * Rechaza identificadores con formato inválido y, de los válidos, los que no
     * resuelven (DOI no registrado / URL que no responde). Esta segunda revisión
     * hace una petición HTTP por identificador, así que solo corre en guardados
     * reales (ver validate() y validateSubmission()), no en cada borrador del envío.
     */
    private function addErrors(array &$errors, ?string $value): void
    {
        $ids = DatasetIdentifiers::parse($value);
        $messages = [];
        if ($ids['invalid']) {
            $messages[] = __('plugins.generic.datasetLink.field.invalid', ['values' => implode(', ', $ids['invalid'])]);
        }
        if ($ids['valid']) {
            $unreachable = DatasetIdentifiers::checkReachable($ids['valid'])['unreachable'];
            if ($unreachable) {
                $messages[] = __('plugins.generic.datasetLink.field.unreachable', ['values' => implode(', ', $unreachable)]);
            }
        }
        if ($messages) {
            $errors[self::FIELD] = $messages;
        }
    }

    /** Muestra los datasets en la página del artículo */
    public function showInArticle(string $hookName, array $args): bool
    {
        $templateMgr = $args[1];
        $output = &$args[2];

        $publication = $templateMgr->getTemplateVars('publication');
        $ids = DatasetIdentifiers::parse($publication?->getData(self::FIELD))['valid'];
        if ($ids) {
            $templateMgr->assign('datasetLinks', array_map(
                fn (string $id) => DatasetIdentifiers::url($id),
                $ids
            ));
            $output .= $templateMgr->fetch($this->getTemplateResource('datasets.tpl'));
        }
        return Hook::CONTINUE;
    }

    /** Agrega los datasets al registro Dublin Core que entrega OAI-PMH */
    public function addToDublinCore(string $hookName, array $args): bool
    {
        $article = $args[1];
        $description = $args[4];

        $value = $article->getCurrentPublication()?->getData(self::FIELD);
        foreach (DatasetIdentifiers::parse($value)['valid'] as $id) {
            $description->addStatement('dc:relation', DatasetIdentifiers::url($id));
            // Sintaxis de OpenAIRE: indica que la relación es un dataset
            $scheme = DatasetIdentifiers::isDoi($id) ? 'doi' : 'url';
            $description->addStatement('dc:relation', "info:eu-repo/semantics/dataset/{$scheme}/{$id}");
        }
        return Hook::CONTINUE;
    }
}
