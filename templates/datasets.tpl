{**
 * plugins/generic/datasetLink/templates/datasets.tpl
 *
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @uses $datasetLinks array URL de los datasets del artículo
 *}
<section class="item dataset_links">
	<h2 class="label">{translate key="plugins.generic.datasetLink.article.heading"}</h2>
	<div class="value">
		{foreach from=$datasetLinks item=datasetLink}
			<p><a href="{$datasetLink|escape}">{$datasetLink|escape}</a></p>
		{/foreach}
	</div>
</section>
