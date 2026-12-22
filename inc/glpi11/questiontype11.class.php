<?php

use Glpi\Application\View\TemplateRenderer;
use Glpi\DBAL\JsonFieldInterface;
use Glpi\Form\Question;
use Glpi\Form\QuestionType\AbstractQuestionType;
use Glpi\Form\QuestionType\QuestionTypeCategory;
use Glpi\Form\QuestionType\QuestionTypeItem;
use Glpi\Form\QuestionType\QuestionTypeItemDropdown;

if (!defined('GLPI_ROOT')) {
   die("Sorry. You can't access this file directly");
}

class PluginDynamicfieldsQuestiontype11 extends AbstractQuestionType
{
   public function getName(): string {
      return __('Dynamic field', 'dynamicfields');
   }

   public function getIcon(): string {
      return 'ti ti-wand';
   }

   public function getCategory(): \Glpi\Form\QuestionType\QuestionTypeCategoryInterface {
      return QuestionTypeCategory::SHORT_ANSWER;
   }

   public function getWeight(): int {
      return 100;
   }

   public function isAllowedForUnauthenticatedAccess(): bool {
      return false;
   }

   public function getExtraDataConfigClass(): ?string {
      return PluginDynamicfieldsQuestionExtraDataConfig::class;
   }

   public function validateExtraDataInput(array $input): bool {
      $config = PluginDynamicfieldsHelper::normalizeDynamicFieldConfig($input);
      $source = (int)$config['source_question_id'];
      $attributes = $config['attributes'];
      if ($source <= 0 || empty($attributes)) {
         return false;
      }
      $sourceQuestion = new Question();
      if (!$sourceQuestion->getFromDB($source)) {
         return false;
      }
      $formId = $this->resolveFormIdFromInput($input, $sourceQuestion);
      $currentQuestionId = (int)($input['question_id'] ?? $input['id'] ?? 0);
      if (!PluginDynamicfieldsHelper::isGlpi11SourceQuestionCompatible($sourceQuestion, $formId, $currentQuestionId)) {
         return false;
      }
      $raw = $sourceQuestion->fields['extra_data'] ?? '{}';
      $extra = is_string($raw) ? json_decode($raw, true) : $raw;
      $itemtype = is_array($extra) ? (string)($extra['itemtype'] ?? '') : '';
      return PluginDynamicfieldsHelper::areAllowedDynamicAttributes($itemtype, $attributes);
   }

   public function prepareExtraData(array $input): array {
      $config = PluginDynamicfieldsHelper::normalizeDynamicFieldConfig($input);
      if (!$this->validateExtraDataInput($input)) {
         return [
            'source_question_id' => 0,
            'attribute'          => '',
            'attributes'         => [],
            'separator'          => PluginDynamicfieldsHelper::DEFAULT_SEPARATOR,
            'fallback'           => '',
            'template'           => '',
         ];
      }
      return [
         'source_question_id' => $config['source_question_id'],
         'attribute'          => $config['attribute'],
         'attributes'         => $config['attributes'],
         'separator'          => $config['separator'],
         'fallback'           => $config['fallback'],
         'template'           => $config['template'],
      ];
   }

   private function resolveFormIdFromInput(array $input, Question $sourceQuestion): int {
      $formId = (int)($input['forms_forms_id'] ?? $input['form_id'] ?? 0);
      if ($formId > 0) {
         return $formId;
      }
      $sectionId = (int)($input['forms_sections_id'] ?? 0);
      if ($sectionId > 0) {
         $section = new \Glpi\Form\Section();
         if ($section->getFromDB($sectionId)) {
            return (int)($section->fields['forms_forms_id'] ?? 0);
         }
      }
      return PluginDynamicfieldsHelper::getGlpi11QuestionFormId($sourceQuestion);
   }

   public function getExtraDataConfig(array $serialized_data): ?JsonFieldInterface {
      if (empty($serialized_data)) {
         return new PluginDynamicfieldsQuestionExtraDataConfig();
      }
      return PluginDynamicfieldsQuestionExtraDataConfig::jsonDeserialize($serialized_data);
   }

   public function getDefaultValueConfigClass(): ?string {
      return null;
   }

   public function renderAdministrationTemplate(?Question $question): string {
      $sourceId = 0;
      $attribute = '';
      $selectedAttributes = [];
      $separator = PluginDynamicfieldsHelper::DEFAULT_SEPARATOR;
      $fallback = '';
      $template = '';
      if ($question !== null) {
         $raw = $question->fields['extra_data'] ?? '{}';
         $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
         $config = $this->getExtraDataConfig(is_array($decoded) ? $decoded : []);
         if ($config instanceof PluginDynamicfieldsQuestionExtraDataConfig) {
            $sourceId = $config->getSourceQuestionId();
            $attribute = $config->getAttribute();
            $selectedAttributes = $config->getAttributes();
            $separator = $config->getSeparator();
            $fallback = $config->getFallback();
            $template = $config->getTemplate();
         }
      }

      $sourceQuestions = $this->getSourceQuestions($question);
      $attributes = [];
      if ($sourceId > 0) {
         $attributes = $this->getAttributesForSourceQuestionId($sourceId);
      }

      $twig = TemplateRenderer::getInstance();
      return $twig->render('@dynamicfields/questiontype/administration.html.twig', [
         'question'            => $question,
         'source_question_id'  => $sourceId,
         'attribute'           => $attribute,
         'selected_attributes' => $selectedAttributes,
         'separator'           => $separator,
         'fallback'            => $fallback,
         'template'            => $template,
         'source_questions'    => $sourceQuestions,
         'attributes'          => $attributes,
         'ajax_url'            => PluginDynamicfieldsHelper::getAjaxUrl(),
         'csrf_token'          => PluginDynamicfieldsHelper::getCsrfToken(),
      ]);
   }

   public function renderAdministrationOptionsTemplate(?Question $question): string {
      return '';
   }

   public function renderEndUserTemplate(Question $question): string {
      $raw = $question->fields['extra_data'] ?? '{}';
      $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
      $config = $this->getExtraDataConfig(is_array($decoded) ? $decoded : []);
      $sourceId = 0;
      $attribute = '';
      $selectedAttributes = [];
      $separator = PluginDynamicfieldsHelper::DEFAULT_SEPARATOR;
      $fallback = '';
      $template = '';
      if ($config instanceof PluginDynamicfieldsQuestionExtraDataConfig) {
         $sourceId = $config->getSourceQuestionId();
         $attribute = $config->getAttribute();
         $selectedAttributes = $config->getAttributes();
         $separator = $config->getSeparator();
         $fallback = $config->getFallback();
         $template = $config->getTemplate();
      }

      // Accessible name (issue #17): an untitled question must not render
      // a field without a name. Fall back to the friendly label(s) of the
      // configured attribute(s). This does not rename the question: GLPI
      // owns the question title shown in the ticket summary, so existing
      // untitled questions should still be renamed in the editor.
      $attributeLabels = [];
      if (trim((string)($question->fields['name'] ?? '')) === '') {
         $dynamicConfig = PluginDynamicfieldsHelper::getGlpi11DynamicConfigFromQuestion($question);
         foreach ($selectedAttributes as $selectedAttribute) {
            $label = PluginDynamicfieldsHelper::getAttributeDisplayLabel(
               (string)($dynamicConfig['itemtype'] ?? ''),
               (string)$selectedAttribute
            );
            if ($label !== '') {
               $attributeLabels[] = $label;
            }
         }
      }
      $accessibleName = PluginDynamicfieldsHelper::buildAccessibleQuestionName(
         (string)($question->fields['name'] ?? ''),
         $attributeLabels,
         __('Dynamic field', 'dynamicfields')
      );

      $twig = TemplateRenderer::getInstance();
      return $twig->render('@dynamicfields/questiontype/end_user.html.twig', [
         'question'            => $question,
         'accessible_name'     => $accessibleName,
         'source_question_id'  => $sourceId,
         'attribute'           => $attribute,
         'selected_attributes' => $selectedAttributes,
         'separator'           => $separator,
         'fallback'            => $fallback,
         'template'            => $template,
         'ajax_url'            => PluginDynamicfieldsHelper::getAjaxUrl(),
         'csrf_token'          => PluginDynamicfieldsHelper::getCsrfToken(),
      ]);
   }

   // Note: formatRawAnswer() only formats the answer value. The question
   // title printed next to it in the ticket is GLPI's, so an untitled
   // question can only be fixed by renaming it in the editor; the
   // accessible-name fallback in renderEndUserTemplate() covers the form.
   public function formatRawAnswer(mixed $answer, Question $question): string {
      if (is_array($answer)) {
         $answer = $answer['value'] ?? reset($answer);
      }
      if ($answer === null) {
         return '';
      }
      return (string)$answer;
   }

   public function prepareEndUserAnswer(Question $question, mixed $answer): mixed {
      // Dynamic field value is server-computed from the source question answer.
      // Ignore client-submitted value to prevent spoofing (issue #1).
      $formId = PluginDynamicfieldsHelper::getGlpi11QuestionFormId($question);
      $config = PluginDynamicfieldsHelper::getGlpi11DynamicConfigFromQuestion($question);
      $sourceId = (int)$config['source_question_id'];
      $attributes = $config['attributes'];
      $source = new Question();
      if (
         $sourceId <= 0
         || empty($attributes)
         || !$source->getFromDB($sourceId)
         || !PluginDynamicfieldsHelper::isGlpi11SourceQuestionCompatible($source, $formId, (int)$question->getID())
      ) {
         return '';
      }
      $sourceRaw = $source->fields['extra_data'] ?? '{}';
      $sourceExtra = is_string($sourceRaw) ? json_decode($sourceRaw, true) : $sourceRaw;
      $itemtype = is_array($sourceExtra) ? (string)($sourceExtra['itemtype'] ?? '') : '';
      if (!PluginDynamicfieldsHelper::areAllowedDynamicAttributes($itemtype, $attributes)) {
         return '';
      }

      $itemsId = 0;
      // Prefer source answer from request payload (server-side recomputation, issue #1).
      // GLPI 11 names inputs `answers_<id>`, so look for the flat key first
      // (issue #13: reading only $_POST['answers'] always resolved empty).
      $sourceAnswer = PluginDynamicfieldsHelper::extractSourceAnswer($_POST, $sourceId)
         ?? PluginDynamicfieldsHelper::extractSourceAnswer($_REQUEST, $sourceId);
      $itemsId = PluginDynamicfieldsHelper::extractItemsIdFromAnswer($sourceAnswer);
      // Fallback: some callers may pass the source id in the answer payload.
      if ($itemsId <= 0 && is_array($answer)) {
         $itemsId = PluginDynamicfieldsHelper::extractItemsIdFromAnswer($answer['source_items_id'] ?? $answer['items_id'] ?? $answer['value'] ?? null);
      }
      $resolved = PluginDynamicfieldsHelper::resolveConfiguredValue($itemtype, $itemsId, $config);
      return (string)($resolved['value'] ?? '');
   }

   public function getFormEditorJsOptions(): string {
      return <<<JS
      {
         "extractDefaultValue": function (question) { return null; },
         "convertDefaultValue": function (question, value) { return value; }
      }
JS;
   }

   /**
    * @return array<int,string>
    */
   private function getSourceQuestions(?Question $question): array {
      $formId = 0;
      $currentQuestionId = 0;

      if ($question !== null) {
         $currentQuestionId = (int)$question->getID();
         $sectionId = (int)($question->fields['forms_sections_id'] ?? 0);
         if ($sectionId > 0) {
            $section = new \Glpi\Form\Section();
            if ($section->getFromDB($sectionId)) {
               $formId = (int)$section->fields['forms_forms_id'];
            }
         }
      }

      if ($formId <= 0) {
         $formId = (int)($_REQUEST['id'] ?? $_GET['id'] ?? $_POST['id'] ?? 0);
      }
      if ($formId <= 0) {
         return [];
      }

      return $this->getSourceQuestionsForForm($formId, $currentQuestionId);
   }

   /**
    * @return array<int,array{id:int,label:string,section:string}>
    */
   public function getSourceQuestionRowsForForm(int $formId, int $currentQuestionId = 0): array {
      static $cache = [];

      $rows = [];
      if ($formId <= 0) {
         return $rows;
      }

      $cacheKey = $formId . ':' . $currentQuestionId;
      if (array_key_exists($cacheKey, $cache)) {
         return $cache[$cacheKey];
      }

      global $DB;
      $iterator = $DB->request([
         'SELECT' => [
            'glpi_forms_questions.id',
            'glpi_forms_questions.name',
            'glpi_forms_questions.type',
            'glpi_forms_questions.extra_data',
            'glpi_forms_sections.name AS section_name',
         ],
         'FROM' => 'glpi_forms_questions',
         'INNER JOIN' => [
            'glpi_forms_sections' => [
               'ON' => [
                  'glpi_forms_questions' => 'forms_sections_id',
                  'glpi_forms_sections' => 'id',
               ],
            ],
         ],
         'WHERE' => [
            'glpi_forms_sections.forms_forms_id' => $formId,
         ],
         'ORDER' => [
            'glpi_forms_sections.rank ASC',
            'glpi_forms_questions.vertical_rank ASC',
            'glpi_forms_questions.id ASC',
         ],
      ]);

      foreach ($iterator as $q) {
         $qid = (int)$q['id'];
         if ($currentQuestionId > 0 && $qid === $currentQuestionId) {
            break;
         }
         $type = (string)($q['type'] ?? '');
         if ($type === '' || (!is_a($type, QuestionTypeItem::class, true) && !is_a($type, QuestionTypeItemDropdown::class, true))) {
            continue;
         }
         $itemtype = $this->getItemtypeFromQuestionRow($q);
         $label = (string)$q['name'];
         if ($itemtype !== '' && class_exists($itemtype)) {
            $label = sprintf('[%s] %s', $itemtype::getTypeName(1), $q['name']);
         }
         $rows[] = [
            'id' => $qid,
            'label' => $label,
            'section' => (string)($q['section_name'] ?? ''),
         ];
      }

      return $cache[$cacheKey] = $rows;
   }

   /**
    * @return array<int,string>
    */
   public function getSourceQuestionsForForm(int $formId, int $currentQuestionId = 0): array {
      $options = [];
      foreach ($this->getSourceQuestionRowsForForm($formId, $currentQuestionId) as $row) {
         $options[(int)$row['id']] = (string)$row['label'];
      }
      return $options;
   }

   private function getItemtypeFromQuestionRow(array $q): string {
      $raw = $q['extra_data'] ?? '{}';
      $extra = is_string($raw) ? json_decode($raw, true) : $raw;
      if (is_array($extra) && !empty($extra['itemtype']) && is_string($extra['itemtype'])) {
         return $extra['itemtype'];
      }
      return '';
   }

   /**
    * @return array<string,string>
    */
   public function getAttributesForSourceQuestionId(int $sourceQuestionId): array {
      $q = new Question();
      if (!$q->getFromDB($sourceQuestionId)) {
         return [];
      }
      $itemtype = $this->getItemtypeFromQuestionRow($q->fields);
      if ($itemtype === '') {
         return [];
      }
      return PluginDynamicfieldsHelper::getAttributesForItemtype($itemtype);
   }
}
