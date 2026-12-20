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
      $source = $input['source_question_id'] ?? 0;
      $attribute = $input['attribute'] ?? '';
      if (!is_numeric($source) || (int)$source < 0) {
         return false;
      }
      if ($attribute !== '' && !preg_match('/^[a-z0-9_]+$/', (string)$attribute)) {
         return false;
      }
      return true;
   }

   public function prepareExtraData(array $input): array {
      return [
         'source_question_id' => (int)($input['source_question_id'] ?? 0),
         'attribute'          => preg_match('/^[a-z0-9_]+$/', (string)($input['attribute'] ?? ''))
            ? (string)$input['attribute'] : '',
      ];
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
      if ($question !== null) {
         $raw = $question->fields['extra_data'] ?? '{}';
         $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
         $config = $this->getExtraDataConfig(is_array($decoded) ? $decoded : []);
         if ($config instanceof PluginDynamicfieldsQuestionExtraDataConfig) {
            $sourceId = $config->getSourceQuestionId();
            $attribute = $config->getAttribute();
         }
      }

      $sourceQuestions = $this->getSourceQuestions($question);
      $attributes = [];
      if ($sourceId > 0) {
         $attributes = $this->getAttributesForSourceQuestionId($sourceId);
      }

      $twig = TemplateRenderer::getInstance();
      return $twig->render('@dynamicfields/questiontype/administration.html.twig', [
         'question'           => $question,
         'source_question_id' => $sourceId,
         'attribute'          => $attribute,
         'source_questions'   => $sourceQuestions,
         'attributes'         => $attributes,
         'ajax_url'           => PluginDynamicfieldsHelper::getAjaxUrl(),
         'csrf_token'         => PluginDynamicfieldsHelper::getCsrfToken(),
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
      if ($config instanceof PluginDynamicfieldsQuestionExtraDataConfig) {
         $sourceId = $config->getSourceQuestionId();
         $attribute = $config->getAttribute();
      }

      $twig = TemplateRenderer::getInstance();
      return $twig->render('@dynamicfields/questiontype/end_user.html.twig', [
         'question'           => $question,
         'source_question_id' => $sourceId,
         'attribute'          => $attribute,
         'ajax_url'           => PluginDynamicfieldsHelper::getAjaxUrl(),
         'csrf_token'         => PluginDynamicfieldsHelper::getCsrfToken(),
      ]);
   }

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
      if (is_array($answer)) {
         return (string)($answer['value'] ?? reset($answer) ?? '');
      }
      if ($answer === null) {
         return '';
      }
      return (string)$answer;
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
    * @return array<int,string>
    */
   public function getSourceQuestionsForForm(int $formId, int $currentQuestionId = 0): array {
      $options = [];
      if ($formId <= 0) {
         return $options;
      }

      $sections = (new \Glpi\Form\Section())->find(['forms_forms_id' => $formId], ['rank ASC', 'id ASC']);
      foreach ($sections as $s) {
         $qs = (new Question())->find(['forms_sections_id' => (int)$s['id']], ['vertical_rank ASC', 'id ASC']);
         foreach ($qs as $q) {
            $qid = (int)$q['id'];
            if ($currentQuestionId > 0 && $qid === $currentQuestionId) {
               return $options;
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
            $options[$qid] = $label;
         }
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
