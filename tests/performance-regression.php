<?php

use Glpi\Form\Question;
use Glpi\Form\QuestionType\QuestionTypeItem;
use Glpi\Form\QuestionType\QuestionTypeItemDropdown;

function df_fail(string $message): void {
   fwrite(STDERR, "FAIL: " . $message . "\n");
   exit(1);
}

$root = getenv('GLPI_ROOT') ?: '/var/www/glpi';
$configFile = getenv('GLPI_CONFIG_DB') ?: (is_file('/var/glpi/config/config_db.php') ? '/var/glpi/config/config_db.php' : $root . '/config/config_db.php');

require $root . '/vendor/autoload.php';
require $configFile;

global $DB;
$DB = new DB();
$DB->connect();

require_once dirname(__DIR__) . '/inc/helper.class.php';
require_once dirname(__DIR__) . '/inc/glpi11/questiontype11.class.php';

function df_legacy_source_questions(int $formId, int $currentQuestionId, PluginDynamicfieldsQuestiontype11 $type): array {
   global $DB;

   $options = [];
   $sections = (new \Glpi\Form\Section())->find(['forms_forms_id' => $formId], ['rank ASC', 'id ASC']);
   foreach ($sections as $section) {
      $questions = (new Question())->find(['forms_sections_id' => (int)$section['id']], ['vertical_rank ASC', 'id ASC']);
      foreach ($questions as $question) {
         $qid = (int)$question['id'];
         if ($currentQuestionId > 0 && $qid === $currentQuestionId) {
            return $options;
         }
         $questionType = (string)($question['type'] ?? '');
         if (
            $questionType === ''
            || (
               !is_a($questionType, QuestionTypeItem::class, true)
               && !is_a($questionType, QuestionTypeItemDropdown::class, true)
            )
         ) {
            continue;
         }
         $raw = $question['extra_data'] ?? '{}';
         $extra = is_string($raw) ? json_decode($raw, true) : $raw;
         $itemtype = is_array($extra) ? (string)($extra['itemtype'] ?? '') : '';
         $label = (string)$question['name'];
         if ($itemtype !== '' && class_exists($itemtype)) {
            $label = sprintf('[%s] %s', $itemtype::getTypeName(1), $question['name']);
         }
         $options[$qid] = $label;
      }
   }
   return $options;
}

$formRow = $DB->request(['SELECT' => ['id'], 'FROM' => 'glpi_forms_forms', 'LIMIT' => 1])->current();
if (!$formRow) {
   df_fail('no GLPI 11 form available for regression test');
}
$formId = (int)$formRow['id'];

$questionIds = [];
foreach ($DB->request(['SELECT' => ['id'], 'FROM' => 'glpi_forms_questions', 'LIMIT' => 6]) as $row) {
   $questionIds[] = (int)$row['id'];
}

$type = new PluginDynamicfieldsQuestiontype11();
foreach (array_merge([0], $questionIds) as $currentQuestionId) {
   $expected = df_legacy_source_questions($formId, $currentQuestionId, $type);
   $actual = $type->getSourceQuestionsForForm($formId, $currentQuestionId);
   if ($expected !== $actual) {
      df_fail('source questions mismatch for current question ' . $currentQuestionId);
   }
}
echo "source questions: OK\n";

$attributesA = PluginDynamicfieldsHelper::getAttributesForItemtype('Computer');
$attributesB = PluginDynamicfieldsHelper::getAttributesForItemtype('Computer');
if ($attributesA !== $attributesB) {
   df_fail('attribute cache returned different data');
}
if (!isset($attributesA['name']) || isset($attributesA['passwd']) || isset($attributesA['phone'])) {
   df_fail('attribute allowlist regression');
}
echo "attribute cache: OK\n";

$_SESSION['dynamicfields_ajax_rate'] = ['window_start' => time(), 'count' => 0];
PluginDynamicfieldsHelper::enforceAjaxRateLimit(10, 60);
if ((int)($_SESSION['dynamicfields_ajax_rate']['count'] ?? 0) !== 1) {
   df_fail('rate limit counter was not incremented');
}
echo "rate limit: OK\n";

$start = microtime(true);
for ($i = 0; $i < 20; $i++) {
   $type->getSourceQuestionsForForm($formId, 0);
}
$elapsed = microtime(true) - $start;
echo sprintf("bench: 20 source-question calls in %.4fs (%.3fs/call)\n", $elapsed, $elapsed / 20);

echo "ALL OK\n";
