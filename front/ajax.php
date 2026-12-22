<?php
/*
 * -------------------------------------------------------------------------
 *  GLPI Plugin "Campos Dinâmicos Formulário" (dynamicfields)
 *  -------------------------------------------------------------------------
 *  AJAX endpoints of the plugin.
 *
 *  Actions:
 *   - get_attributes  (designer)   -> HTML snippet for the "Attribute"
 *     parameter dropdown, based on the selected source question.
 *   - get_field_value (end user)   -> JSON {value, display} with the value
 *     of the chosen attribute for the item selected in the source question.
 *   - get_source_questions_glpi11 / get_attributes_glpi11 / get_field_value_glpi11
 *     (GLPI 11 native forms)
 *
 *  All actions require an authenticated session and a valid CSRF token.
 *  The token is accepted via X-Glpi-Csrf-Token header or _glpi_csrf_token
 *  request param and is validated without being consumed.
 *  -------------------------------------------------------------------------
 *  LICENSE: GPL-2.0+
 *  -------------------------------------------------------------------------
 */

include('../../../inc/includes.php');

Session::checkLoginUser();

header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (!defined('GLPI_KEEP_CSRF_TOKEN')) {
   define('GLPI_KEEP_CSRF_TOKEN', true);
}

$provided_token = $_SERVER['HTTP_X_GLPI_CSRF_TOKEN'] ?? ($_REQUEST['_glpi_csrf_token'] ?? null);
if ($provided_token === null || $provided_token === '' || !Session::validateCSRF(['_glpi_csrf_token' => $provided_token], true)) {
   http_response_code(403);
   header('Content-Type: application/json; charset=UTF-8');
   echo json_encode(['error' => 'invalid_csrf']);
   exit;
}

$action = $_REQUEST['action'] ?? '';
if ($action === '') {
   http_response_code(400);
   exit;
}

PluginDynamicfieldsHelper::enforceAjaxRateLimit();

switch ($action) {
   case 'get_attributes':
      getAttributes();
      break;

   case 'get_field_value':
      getFieldValue();
      break;

   case 'get_source_questions_glpi11':
      getSourceQuestionsGlpi11();
      break;

   case 'get_attributes_glpi11':
      getAttributesGlpi11();
      break;

   case 'get_field_value_glpi11':
      getFieldValueGlpi11();
      break;

   default:
      http_response_code(400);
      exit;
}

/**
 * Designer endpoint: re-renders the attribute parameter dropdown when the
 * designer changes the source question.
 */
function getAttributes() {
   $sourceQuestionId = (int)($_REQUEST['source_question_id'] ?? 0);
   $questionId       = (int)($_REQUEST['question_id'] ?? 0);
   if ($sourceQuestionId <= 0) {
      http_response_code(400);
      exit;
   }

   $source = new PluginFormcreatorQuestion();
   if (!$source->getFromDB($sourceQuestionId)) {
      http_response_code(404);
      exit;
   }
   $formId = PluginDynamicfieldsHelper::getFormcreatorQuestionFormId($source);
   $form = new PluginFormcreatorForm();
   if ($formId <= 0 || !$form->getFromDB($formId) || !PluginDynamicfieldsHelper::canViewFormcreatorFormByQuestion($source)) {
      http_response_code(403);
      exit;
   }
   if (!PluginDynamicfieldsHelper::canUpdateFormcreatorFormByQuestion($source)) {
      http_response_code(403);
      exit;
   }
   if ($questionId > 0) {
      $question = new PluginFormcreatorQuestion();
      if (!$question->getFromDB($questionId) || PluginDynamicfieldsHelper::getFormcreatorQuestionFormId($question) !== $formId) {
         http_response_code(404);
         exit;
      }
   }
   if (!PluginDynamicfieldsHelper::isFormcreatorSourceQuestionCompatible($source, $formId, $questionId)) {
      http_response_code(403);
      exit;
   }

   // Validate fieldtype parameter (only alphanumeric and underscores allowed)
   $rawFieldtype = (string)($_REQUEST['fieldtype'] ?? 'dynamic');
   $fieldtype = preg_match('/^[a-z0-9_]+$/i', $rawFieldtype) ? $rawFieldtype : 'dynamic';

   // The designer may be editing an existing question whose type was just
   // changed to "dynamic" but not saved yet: the question loaded from the DB
   // still has its OLD fieldtype. The parameters must be rendered under the
   // CURRENT designer fieldtype (which is always "dynamic" for this plugin),
   // otherwise the name would be _parameters[oldtype][attribute] and the save
   // would be rejected by Formcreator's checkBeforeSave().
   if ($questionId > 0) {
      $question = new PluginFormcreatorQuestion();
      if (!$question->getFromDB($questionId) || (method_exists($question, 'canViewItem') && !$question->canViewItem())) {
         http_response_code(404);
         exit;
      }
      $question->fields['fieldtype'] = $fieldtype;
   } else {
      $question = new PluginFormcreatorQuestion();
      $question->getEmpty();
      $question->fields['fieldtype'] = $fieldtype;
   }

   // Keep the currently saved attribute as the selected value
   $savedValue = '';
   if ($questionId > 0) {
      $attribute = new PluginDynamicfieldsAttributeParameter();
      $attribute->getFromDBByCrit([
         'plugin_formcreator_questions_id' => $questionId,
         'fieldname'                        => 'attribute',
      ]);
      if (!$attribute->isNewItem()) {
         $savedValue = (string)$attribute->fields['values'];
      }
   }

   echo PluginDynamicfieldsAttributeParameter::renderForSource($question, $sourceQuestionId, $savedValue);
   exit;
}

/**
 * End-user endpoint: computes the attribute value of the item selected in
 * the source question.
 */
function getFieldValue() {
   $config           = PluginDynamicfieldsHelper::normalizeDynamicFieldConfig($_REQUEST);
   $sourceQuestionId = (int)$config['source_question_id'];
   $questionId       = (int)($_REQUEST['question_id'] ?? 0);
   $itemsId          = $_REQUEST['items_id'] ?? '';
   $attributes       = $config['attributes'];
   $result = ['value' => '', 'display' => ''];

   if ($sourceQuestionId <= 0 || empty($attributes)) {
      http_response_code(400);
      header('Content-Type: application/json; charset=UTF-8');
      echo json_encode($result);
      exit;
   }

   $source = new PluginFormcreatorQuestion();
   if (!$source->getFromDB($sourceQuestionId)) {
      http_response_code(404);
      header('Content-Type: application/json; charset=UTF-8');
      echo json_encode($result);
      exit;
   }
   $formId = PluginDynamicfieldsHelper::getFormcreatorQuestionFormId($source);
   $form = new PluginFormcreatorForm();
   if ($formId <= 0 || !$form->getFromDB($formId) || !PluginDynamicfieldsHelper::canViewFormcreatorFormByQuestion($source)) {
      http_response_code(403);
      header('Content-Type: application/json; charset=UTF-8');
      echo json_encode(['error' => 'forbidden']);
      exit;
   }
   if ($questionId > 0) {
      $question = new PluginFormcreatorQuestion();
      if (!$question->getFromDB($questionId) || PluginDynamicfieldsHelper::getFormcreatorQuestionFormId($question) !== $formId) {
         http_response_code(404);
         header('Content-Type: application/json; charset=UTF-8');
         echo json_encode($result);
         exit;
      }
   }
   if (!PluginDynamicfieldsHelper::isFormcreatorSourceQuestionCompatible($source, $formId, $questionId)) {
      http_response_code(403);
      header('Content-Type: application/json; charset=UTF-8');
      echo json_encode(['error' => 'forbidden']);
      exit;
   }
   $itemtype = PluginDynamicfieldsHelper::getItemtypeForQuestion($source);
   if (!PluginDynamicfieldsHelper::areAllowedDynamicAttributes($itemtype, $attributes)) {
      http_response_code(403);
      header('Content-Type: application/json; charset=UTF-8');
      echo json_encode(['error' => 'forbidden']);
      exit;
   }

   $result = PluginDynamicfieldsHelper::resolveConfiguredValue($itemtype, $itemsId, $config);
   header('Content-Type: application/json; charset=UTF-8');
   echo json_encode($result, JSON_UNESCAPED_UNICODE);
   exit;
}

/**
 * GLPI 11 native-form endpoint: returns compatible source questions for a form.
 */
function getSourceQuestionsGlpi11() {
   $formId     = (int)($_REQUEST['form_id'] ?? 0);
   $questionId = (int)($_REQUEST['question_id'] ?? 0);
   $out = ['questions' => []];
   if ($formId <= 0) {
      http_response_code(400);
      header('Content-Type: application/json; charset=UTF-8');
      echo json_encode($out);
      exit;
   }
   $form = new \Glpi\Form\Form();
   if (!$form->getFromDB($formId) || !$form->can($formId, UPDATE)) {
      http_response_code(403);
      header('Content-Type: application/json; charset=UTF-8');
      echo json_encode(['error' => 'forbidden']);
      exit;
   }
   if ($questionId > 0) {
      $current = new \Glpi\Form\Question();
      if (!$current->getFromDB($questionId) || PluginDynamicfieldsHelper::getGlpi11QuestionFormId($current) !== $formId) {
         http_response_code(404);
         header('Content-Type: application/json; charset=UTF-8');
         echo json_encode($out);
         exit;
      }
   }

   if (class_exists('PluginDynamicfieldsQuestiontype11')) {
      $questionType = new PluginDynamicfieldsQuestiontype11();
      foreach ($questionType->getSourceQuestionRowsForForm($formId, $questionId) as $row) {
         $out['questions'][] = [
            'value' => (int)$row['id'],
            'label' => (string)$row['label'],
            'group' => (string)$row['section'],
         ];
      }
   }

   header('Content-Type: application/json; charset=UTF-8');
   echo json_encode($out, JSON_UNESCAPED_UNICODE);
   exit;
}

/**
 * GLPI 11 native-form endpoint: returns JSON list of attributes for a source question.
 */
function getAttributesGlpi11() {
   $sourceQuestionId = (int)($_REQUEST['source_question_id'] ?? 0);
   $questionId = (int)($_REQUEST['question_id'] ?? 0);
   $out = ['attributes' => []];
   if ($sourceQuestionId <= 0) {
      http_response_code(400);
      header('Content-Type: application/json; charset=UTF-8');
      echo json_encode($out);
      exit;
   }
   $q = new \Glpi\Form\Question();
   if (!$q->getFromDB($sourceQuestionId)) {
      http_response_code(404);
      header('Content-Type: application/json; charset=UTF-8');
      echo json_encode($out);
      exit;
   }
   $formId = PluginDynamicfieldsHelper::getGlpi11QuestionFormId($q);
   if ($questionId > 0) {
      $current = new \Glpi\Form\Question();
      if (!$current->getFromDB($questionId) || PluginDynamicfieldsHelper::getGlpi11QuestionFormId($current) !== $formId) {
         http_response_code(404);
         header('Content-Type: application/json; charset=UTF-8');
         echo json_encode($out);
         exit;
      }
   }
   if (!PluginDynamicfieldsHelper::canUpdateGlpi11FormByQuestion($q) || !PluginDynamicfieldsHelper::isGlpi11SourceQuestionCompatible($q, $formId, $questionId)) {
      http_response_code(403);
      header('Content-Type: application/json; charset=UTF-8');
      echo json_encode(['error' => 'forbidden']);
      exit;
   }
   $raw = $q->fields['extra_data'] ?? '{}';
   $extra = is_string($raw) ? json_decode($raw, true) : $raw;
   $itemtype = (is_array($extra) && !empty($extra['itemtype'])) ? (string)$extra['itemtype'] : '';
   $attrs = PluginDynamicfieldsHelper::getAttributesForItemtype($itemtype);
   foreach ($attrs as $k => $label) {
      $out['attributes'][] = ['value' => $k, 'label' => $label];
   }
   header('Content-Type: application/json; charset=UTF-8');
   echo json_encode($out, JSON_UNESCAPED_UNICODE);
   exit;
}

/**
 * GLPI 11 native-form endpoint: resolve value for a source question/item/attribute.
 */
function getFieldValueGlpi11() {
   $config           = PluginDynamicfieldsHelper::normalizeDynamicFieldConfig($_REQUEST);
   $sourceQuestionId = (int)$config['source_question_id'];
   $questionId       = (int)($_REQUEST['question_id'] ?? 0);
   $itemsId          = $_REQUEST['items_id'] ?? '';
   $attributes       = $config['attributes'];
   $result = ['value' => '', 'display' => ''];

   if ($sourceQuestionId <= 0 || empty($attributes)) {
      http_response_code(400);
      header('Content-Type: application/json; charset=UTF-8');
      echo json_encode($result);
      exit;
   }

   $q = new \Glpi\Form\Question();
   if (!$q->getFromDB($sourceQuestionId)) {
      http_response_code(404);
      header('Content-Type: application/json; charset=UTF-8');
      echo json_encode($result);
      exit;
   }
   $formId = PluginDynamicfieldsHelper::getGlpi11QuestionFormId($q);
   if ($questionId > 0) {
      $current = new \Glpi\Form\Question();
      if (!$current->getFromDB($questionId) || PluginDynamicfieldsHelper::getGlpi11QuestionFormId($current) !== $formId) {
         http_response_code(404);
         header('Content-Type: application/json; charset=UTF-8');
         echo json_encode($result);
         exit;
      }
      $qForAccess = $current;
   } else {
      $qForAccess = $q;
   }
   if (!PluginDynamicfieldsHelper::canAnswerGlpi11FormByQuestion($qForAccess)) {
      http_response_code(403);
      header('Content-Type: application/json; charset=UTF-8');
      echo json_encode(['error' => 'forbidden']);
      exit;
   }
   if (!PluginDynamicfieldsHelper::isGlpi11SourceQuestionCompatible($q, $formId, $questionId)) {
      http_response_code(403);
      header('Content-Type: application/json; charset=UTF-8');
      echo json_encode(['error' => 'forbidden']);
      exit;
   }
   $raw = $q->fields['extra_data'] ?? '{}';
   $extra = is_string($raw) ? json_decode($raw, true) : $raw;
   $itemtype = (is_array($extra) && !empty($extra['itemtype'])) ? (string)$extra['itemtype'] : '';
   if (!PluginDynamicfieldsHelper::areAllowedDynamicAttributes($itemtype, $attributes)) {
      http_response_code(403);
      header('Content-Type: application/json; charset=UTF-8');
      echo json_encode(['error' => 'forbidden']);
      exit;
   }
   $result = PluginDynamicfieldsHelper::resolveConfiguredValue($itemtype, $itemsId, $config);

   header('Content-Type: application/json; charset=UTF-8');
   echo json_encode($result, JSON_UNESCAPED_UNICODE);
   exit;
}
