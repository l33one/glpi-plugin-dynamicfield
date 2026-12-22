<?php
/*
 * -------------------------------------------------------------------------
 *  GLPI Plugin "Campos Dinâmicos Formulário" (dynamicfields)
 *  -------------------------------------------------------------------------
 *  Formcreator question type "Campo Dinâmico" (type name: "dynamic").
 *
 *  A read-only field automatically filled with the value of an attribute of
 *  the item selected in a previous question ("GLPI object" or "Dropdown")
 *  of the same form.
 *
 *  Runtime behaviour (see js/dynamicfields.js):
 *   - the field renders an <input type="text" readonly> named
 *     formcreator_field_{id}, carrying data-source-question/data-attribute;
 *   - when the source question changes, an AJAX request
 *     (front/ajax.php?action=get_field_value) resolves the attribute value
 *     of the selected item and the value is injected into the input.
 *
 *  -------------------------------------------------------------------------
 *  LICENSE: GPL-2.0+
 *  -------------------------------------------------------------------------
 */

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Formcreator\Exception\ComparisonException;

if (!defined('GLPI_ROOT')) {
   die("Sorry. You can't access this file directly");
}

class PluginDynamicfieldsField
extends PluginFormcreatorAbstractField
{
   public static function getName(): string {
      return __('Dynamic field', 'dynamicfields');
   }

   public static function canRequire(): bool {
      return true;
   }

   public function isPrerequisites(): bool {
      return Plugin::isPluginActive('formcreator');
   }

   /**
    * The type name of this field. Formcreator derives it from the class
    * name, so it has to be overridden to match the "dynamic" type.
    */
   public function getFieldTypeName(): string {
      return 'dynamic';
   }

   public function isPublicFormCompatible(): bool {
      // The field value is computed client-side through an authenticated
      // AJAX endpoint, so it cannot be used in anonymous/public forms.
      return false;
   }

   public function getEmptyParameters(): array {
      $sourceQuestion = new PluginDynamicfieldsSourceQuestionParameter();
      $sourceQuestion->setField($this, [
         'fieldName' => 'source_question',
         'label'     => __('Source question', 'dynamicfields'),
         'fieldType' => ['dynamic'],
      ]);

      $attribute = new PluginDynamicfieldsAttributeParameter();
      $attribute->setField($this, [
         'fieldName' => 'attribute',
         'label'     => __('Attribute to display', 'dynamicfields'),
         'fieldType' => ['dynamic'],
      ]);

      return [
         'source_question' => $sourceQuestion,
         'attribute'       => $attribute,
      ];
   }

   public function showForm(array $options): void {
      $template = '@dynamicfields/field/dynamicfield.html.twig';
      $parameters = $this->getParameters();
      $this->question->fields['default_values'] = Html::entities_deep($this->question->fields['default_values']);
      $this->deserializeValue($this->question->fields['default_values']);

      TemplateRenderer::getInstance()->display($template, [
         'item'            => $this->question,
         'question_params' => $parameters,
         'params'          => $options,
      ]);
   }

   /**
    * Runtime rendering. Outputs a read-only input whose value is filled by
    * the JS when the user changes the source question.
    */
   public function getRenderedHtml($domain, $canEdit = true): string {
      if (!$canEdit) {
         return (string)$this->value;
      }

      $id        = $this->question->getID();
      $fieldName = 'formcreator_field_' . $id;
      $rand      = mt_rand();
      $domId     = $fieldName . '_' . $rand;

      $parameters = $this->getParameters();
      $sourceQuestionId = (int)($parameters['source_question']->fields['values'] ?? 0);
      $config = PluginDynamicfieldsHelper::normalizeDynamicFieldConfig($parameters['attribute']->fields['values'] ?? '');
      $attributes = $config['attributes'];
      $serializedAttributes = json_encode($attributes, JSON_UNESCAPED_UNICODE);
      if ($serializedAttributes === false) {
         $serializedAttributes = '[]';
      }

      $html = '';
      $html .= Html::input($fieldName, [
         'type'                => 'text',
         'id'                  => $domId,
         'class'               => 'plugin-dynamicfields-value form-control',
         'readonly'            => 'readonly',
         'value'               => Html::cleanInputText($this->value),
         'data-dynamic-field'  => '1',
         'data-source-question' => (string)$sourceQuestionId,
         'data-attribute'      => $config['attribute'],
         'data-attributes'     => $serializedAttributes,
         'data-separator'      => $config['separator'],
         'data-fallback'       => $config['fallback'],
         'data-template'       => $config['template'],
         'data-ajax-url'       => PluginDynamicfieldsHelper::getAjaxUrl(),
         'data-csrf-token'     => PluginDynamicfieldsHelper::getCsrfToken(),
      ]);
      if ($sourceQuestionId > 0 && !empty($attributes)) {
         $html .= Html::scriptBlock("$(function() {
            pluginDynamicfieldsBindField('$fieldName', '$rand');
         });");
      }

      return $html;
   }

   public function serializeValue(PluginFormcreatorFormAnswer $formanswer): string {
      if ($this->value === null || $this->value === '') {
         return '';
      }
      return (string)$this->value;
   }

   public function deserializeValue($value) {
      $this->value = ($value !== null && $value !== '')
         ? (string)$value
         : '';
   }

   public function getValueForDesign(): string {
      return (string)$this->value;
   }

   public function getValueForTargetText($domain, $richText): ?string {
      return (string)$this->value;
   }

   public function getValueForApi() {
      return (string)$this->value;
   }

   public function moveUploads() {
   }

   public function getDocumentsForTarget(): array {
      return [];
   }

   public function hasInput($input): bool {
      return isset($input['formcreator_field_' . $this->question->getID()]);
   }

   public function parseAnswerValues($input, $nonDestructive = false): bool {
      $key = 'formcreator_field_' . $this->question->getID();
      $parameters = $this->getParameters();
      $sourceQuestionId = (int)($parameters['source_question']->fields['values'] ?? 0);
      $config = PluginDynamicfieldsHelper::normalizeDynamicFieldConfig($parameters['attribute']->fields['values'] ?? '');
      $attributes = $config['attributes'];
      $expected = '';

      if ($sourceQuestionId > 0 && !empty($attributes)) {
         $source = new PluginFormcreatorQuestion();
         if ($source->getFromDB($sourceQuestionId)) {
            $formId = PluginDynamicfieldsHelper::getFormcreatorQuestionFormId($this->question);
            if (PluginDynamicfieldsHelper::isFormcreatorSourceQuestionCompatible($source, $formId, (int)$this->question->getID())) {
               $sourceKey = 'formcreator_field_' . $sourceQuestionId;
               $itemsId = $input[$sourceKey] ?? null;
               $itemtype = PluginDynamicfieldsHelper::getItemtypeForQuestion($source);
               if (PluginDynamicfieldsHelper::areAllowedDynamicAttributes($itemtype, $attributes)) {
                  $resolved = PluginDynamicfieldsHelper::resolveConfiguredValue($itemtype, $itemsId, $config);
                  $expected = (string)($resolved['value'] ?? '');
               }
            }
         }
      }

      // Server-computed value only (issue #1). Ignore spoofed client value.
      $this->value = $expected;
      return isset($input[$key]) || $expected !== '';
   }

   public function isValid(): bool {
      if ($this->isRequired() && ($this->value === '' || $this->value === null)) {
         Session::addMessageAfterRedirect(
            __('A required field is empty:', 'formcreator') . ' ' . $this->getLabel(),
            false,
            ERROR
         );
         return false;
      }
      return true;
   }

   public function isValidValue($value): bool {
      return true;
   }

   /**
    * Validate the designer input: the source question must be a previous
    * compatible question and the attribute must exist for its itemtype.
    */
   public function prepareQuestionInputForSave($input) {
      $fieldType = $this->getFieldTypeName();

      // The designer submits the parameters flat
      // (_parameters[fieldtype][paramName] = "value"), but import/export and
      // some callers use an array form (_parameters[fieldtype][paramName] =
      // ['values' => "value"]). Normalize both into ['values' => ...].
      $rawSource = $input['_parameters'][$fieldType]['source_question'] ?? '';
      $sourceQuestionId = is_array($rawSource) ? (int)($rawSource['values'] ?? 0) : (int)$rawSource;

      $rawAttribute = $input['_parameters'][$fieldType]['attribute'] ?? '';
      if (is_array($rawAttribute) && array_key_exists('values', $rawAttribute)) {
         $rawAttribute = $rawAttribute['values'];
      }
      if (is_string($rawAttribute) && trim($rawAttribute) !== '' && trim($rawAttribute)[0] === '{') {
         $config = PluginDynamicfieldsHelper::normalizeDynamicFieldConfig($rawAttribute);
      } else {
         $config = PluginDynamicfieldsHelper::normalizeDynamicFieldConfig(['attribute' => $rawAttribute]);
      }
      $attributes = $config['attributes'];
      $attributeLabel = implode(', ', $attributes);

      if ($sourceQuestionId <= 0) {
         Session::addMessageAfterRedirect(
            __('Select a question of type "GLPI object" or "Dropdown" first.', 'dynamicfields'),
            false,
            ERROR
         );
         return [];
      }

      $source = new PluginFormcreatorQuestion();
      if (!$source->getFromDB($sourceQuestionId)) {
         Session::addMessageAfterRedirect(
            sprintf(__('The attribute "%s" is not valid for the selected source question.', 'dynamicfields'), $attributeLabel),
            false,
            ERROR
         );
         return [];
      }
      $formId = PluginDynamicfieldsHelper::getFormcreatorQuestionFormId($this->question);
      if ($formId <= 0) {
         $formId = PluginDynamicfieldsHelper::getFormcreatorQuestionFormId($source);
      }
      $currentQuestionId = (int)($this->question->getID() ?? 0);
      if (!PluginDynamicfieldsHelper::isFormcreatorSourceQuestionCompatible($source, $formId, $currentQuestionId)) {
         Session::addMessageAfterRedirect(
            __('Select a question of type "GLPI object" or "Dropdown" first.', 'dynamicfields'),
            false,
            ERROR
         );
         return [];
      }

      $itemtype = PluginDynamicfieldsHelper::getItemtypeForQuestion($source);
      if (empty($attributes) || !PluginDynamicfieldsHelper::areAllowedDynamicAttributes($itemtype, $attributes)) {
         Session::addMessageAfterRedirect(
            sprintf(__('The attribute "%s" is not valid for the selected source question.', 'dynamicfields'), $attributeLabel),
            false,
            ERROR
         );
         return [];
      }

      // Normalize back to the array form used by the parameter add/update chain.
      $input['_parameters'][$fieldType]['source_question'] = ['values' => (string)$sourceQuestionId];
      $input['_parameters'][$fieldType]['attribute']       = ['values' => PluginDynamicfieldsHelper::encodeDynamicFieldConfig($config)];

      $input['default_values'] = '';
      return $input;
   }

   public function equals($value): bool {
      $value = html_entity_decode($value);
      return ((string)$this->value) == $value;
   }

   public function notEquals($value): bool {
      return !$this->equals($value);
   }

   public function greaterThan($value): bool {
      $value = html_entity_decode($value);
      return ((string)$this->value) > $value;
   }

   public function lessThan($value): bool {
      $value = html_entity_decode($value);
      return ((string)$this->value) < $value;
   }

   public function regex($value): bool {
      $match = @preg_match($value, (string)$this->value);
      return ($match !== false && $match > 0);
   }

   public function getHtmlIcon() {
      return '<i class="fas fa-bolt" aria-hidden="true"></i>';
   }

   public function isEditableField(): bool {
      return true;
   }

   public function isVisibleField(): bool {
      return true;
   }
}