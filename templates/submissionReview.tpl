{**
 * plugins/generic/datasetLink/templates/submissionReview.tpl
 *
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *}
{capture assign="datasetLinkLabel"}{translate key="plugins.generic.datasetLink.field.label"}{/capture}
{include file="/submission/review-publication-field.tpl" prop="datasetIds" inLocale="" name=$datasetLinkLabel type="string"}
