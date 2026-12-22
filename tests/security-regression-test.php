<?php

require __DIR__ . '/bootstrap.php';
df_test_boot();

use Glpi\Form\Question;

function df_call_without_rights(callable $fn) {
   if (method_exists('Session', 'callAsSystem')) {
      return \Session::callAsSystem($fn);
   }
   return $fn();
}

$_SESSION['glpiID'] = 2;
$_SESSION['glpiname'] = 'glpi';
$_SESSION['glpiactive_entity'] = 0;
$_SESSION['glpiactiveentities'] = [0];

$attrs = PluginDynamicfieldsHelper::getAttributesForItemtype('User');
df_assert_true(isset($attrs['name']), 'User name attribute is exposed');
foreach (['passwd', 'password', 'api_token', 'cookie_token', 'personal_token', 'phone', 'phone2', 'mobile', 'registration_number'] as $sensitive) {
   df_assert_true(!isset($attrs[$sensitive]), 'sensitive attribute hidden from list: ' . $sensitive);
   df_assert_true(!PluginDynamicfieldsHelper::isAllowedDynamicAttribute('User', $sensitive), 'sensitive attribute rejected: ' . $sensitive);
}
df_assert_true(PluginDynamicfieldsHelper::isAllowedDynamicAttribute('User', 'name'), 'allowed attribute accepted: User.name');

$sensitiveValue = df_call_without_rights(static function () {
   return PluginDynamicfieldsHelper::resolveAttributeValue('User', 2, 'passwd');
});
df_assert_same('', $sensitiveValue['value'], 'sensitive attribute value is never returned');

if (class_exists('PluginDynamicfieldsQuestiontype11')) {
   $questionType = new PluginDynamicfieldsQuestiontype11();
   df_assert_true(!$questionType->isAllowedForUnauthenticatedAccess(), 'dynamic field is blocked for anonymous/public forms');

   $form = df_create_form_fixture('DF security test ' . bin2hex(random_bytes(4)));
   $otherForm = df_create_form_fixture('DF other form ' . bin2hex(random_bytes(4)));

   $source = new Question();
   df_assert_true($source->getFromDB($form['source_id']), 'source question fixture loaded');
   $lateSource = new Question();
   df_assert_true($lateSource->getFromDB($form['late_source_id']), 'late source question fixture loaded');
   $otherSource = new Question();
   df_assert_true($otherSource->getFromDB($otherForm['source_id']), 'other form source question fixture loaded');

   df_assert_true(
      PluginDynamicfieldsHelper::isGlpi11SourceQuestionCompatible($source, $form['form_id'], $form['dynamic_id']),
      'previous source question is compatible'
   );
   df_assert_true(
      !PluginDynamicfieldsHelper::isGlpi11SourceQuestionCompatible($lateSource, $form['form_id'], $form['dynamic_id']),
      'source question placed after current is rejected'
   );
   df_assert_true(
      !PluginDynamicfieldsHelper::isGlpi11SourceQuestionCompatible($otherSource, $form['form_id'], $form['dynamic_id']),
      'source question from another form is rejected'
   );

   $optionsByDynamic1 = $questionType->getSourceQuestionsForForm($form['form_id'], $form['dynamic_id']);
   $optionsByDynamic2 = $questionType->getSourceQuestionsForForm($form['form_id'], $form['dynamic2_id']);
   df_assert_true(isset($optionsByDynamic1[$form['source_id']]), 'dynamic field 1 sees earlier source question');
   df_assert_true(isset($optionsByDynamic2[$form['source_id']]), 'dynamic field 2 in sequence sees earlier source question');
   df_assert_true(!isset($optionsByDynamic1[$form['dynamic_id']]), 'current dynamic question is not offered as source');
   df_assert_true(!isset($optionsByDynamic1[$form['late_source_id']]), 'later question is not offered as source');

   df_assert_true(
      $questionType->validateExtraDataInput([
         'source_question_id' => $form['source_id'],
         'attribute' => 'name',
         'question_id' => $form['dynamic_id'],
         'forms_sections_id' => $form['section_id'],
      ]),
      'valid dynamic configuration accepted on save'
   );
   df_assert_true(
      !$questionType->validateExtraDataInput([
         'source_question_id' => $form['late_source_id'],
         'attribute' => 'name',
         'question_id' => $form['dynamic_id'],
         'forms_sections_id' => $form['section_id'],
      ]),
      'late source configuration rejected on save'
   );
   df_assert_true(
      !$questionType->validateExtraDataInput([
         'source_question_id' => $form['source_id'],
         'attribute' => 'passwd',
         'question_id' => $form['dynamic_id'],
         'forms_sections_id' => $form['section_id'],
      ]),
      'sensitive attribute configuration rejected on save'
   );

   $invalidPrepared = $questionType->prepareExtraData([
      'source_question_id' => $form['late_source_id'],
      'attribute' => 'name',
      'question_id' => $form['dynamic_id'],
      'forms_sections_id' => $form['section_id'],
   ]);
   df_assert_same([
      'source_question_id' => 0,
      'attribute' => '',
      'attributes' => [],
      'separator' => ' - ',
      'fallback' => '',
      'template' => '',
   ], $invalidPrepared, 'invalid extra data is cleared on save');

   $locationName = 'DF Location ' . bin2hex(random_bytes(4));
   $locationId = df_create_location_fixture($locationName);
   $dynamic = new Question();
   df_assert_true($dynamic->getFromDB($form['dynamic_id']), 'dynamic question fixture loaded');

   $_POST['answers'] = [$form['source_id'] => ['item_id' => $locationId]];
   $_REQUEST['answers'] = $_POST['answers'];
   $spoofedResult = df_call_without_rights(static function () use ($questionType, $dynamic) {
      return $questionType->prepareEndUserAnswer($dynamic, 'SPOOFED-VALUE');
   });
   df_assert_same($locationName, $spoofedResult, 'spoofed POST value is replaced by server recomputation');

   unset($_POST['answers'], $_REQUEST['answers']);
   $missingResult = df_call_without_rights(static function () use ($questionType, $dynamic) {
      return $questionType->prepareEndUserAnswer($dynamic, 'SPOOFED-VALUE');
   });
   df_assert_same('', $missingResult, 'unresolvable source answer produces empty value');
}

echo "SECURITY REGRESSION OK\n";
