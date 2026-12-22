<?php

require __DIR__ . '/bootstrap.php';
df_test_boot();

use Glpi\Form\Question;

function df_multi_call_without_rights(callable $fn) {
   if (method_exists('Session', 'callAsSystem')) {
      return \Session::callAsSystem($fn);
   }
   return $fn();
}

function df_multi_set_admin_session(): void {
   $DB = df_db();
   $_SESSION['glpiID'] = 2;
   $_SESSION['glpiname'] = 'glpi';
   $_SESSION['glpiactive_entity'] = 0;
   $_SESSION['glpiactiveentities'] = [0];
   $profile = ['id' => 4, 'name' => 'Super-Admin'];
   if (method_exists($DB, 'tableExists') && $DB->tableExists('glpi_profilerights')) {
      foreach ($DB->request([
         'SELECT' => ['name', 'rights'],
         'FROM' => 'glpi_profilerights',
         'WHERE' => ['profiles_id' => 4],
      ]) as $right) {
         $profile[(string)$right['name']] = (int)$right['rights'];
      }
   }
   $_SESSION['glpiactiveprofile'] = $profile;
}

df_multi_set_admin_session();

$legacyConfig = PluginDynamicfieldsHelper::normalizeDynamicFieldConfig('name');
df_assert_same('name', $legacyConfig['attribute'], 'legacy plain attribute config remains readable');
df_assert_same(['name'], $legacyConfig['attributes'], 'legacy plain attribute config maps to one attribute');

$multiConfig = PluginDynamicfieldsHelper::normalizeDynamicFieldConfig([
   'attributes' => ['name', 'comment'],
   'separator' => ' | ',
   'fallback' => 'N/A',
   'template' => '{name} ({comment})',
]);
df_assert_same(['name', 'comment'], $multiConfig['attributes'], 'multiple attributes are normalized');
df_assert_same(' | ', $multiConfig['separator'], 'separator is normalized');
df_assert_same('N/A', $multiConfig['fallback'], 'fallback is normalized');
df_assert_same('{name} ({comment})', $multiConfig['template'], 'template is normalized');

df_assert_same('name', PluginDynamicfieldsHelper::encodeDynamicFieldConfig(['attributes' => ['name']]), 'legacy single attribute encoding stays plain');
$encodedMulti = PluginDynamicfieldsHelper::encodeDynamicFieldConfig($multiConfig);
$decodedMulti = PluginDynamicfieldsHelper::normalizeDynamicFieldConfig($encodedMulti);
df_assert_same($multiConfig['attributes'], $decodedMulti['attributes'], 'multi attribute JSON round-trip');
df_assert_same($multiConfig['separator'], $decodedMulti['separator'], 'separator JSON round-trip');
df_assert_same($multiConfig['fallback'], $decodedMulti['fallback'], 'fallback JSON round-trip');
df_assert_same($multiConfig['template'], $decodedMulti['template'], 'template JSON round-trip');

$_SESSION['glpiID'] = 2;
$_SESSION['glpiname'] = 'glpi';
$_SESSION['glpiactive_entity'] = 0;
$_SESSION['glpiactiveentities'] = [0];

$locationName = 'DF Multi Location ' . bin2hex(random_bytes(4));
$locationComment = 'DF Multi Comment ' . bin2hex(random_bytes(4));
$locationId = df_create_location_fixture($locationName, ['comment' => $locationComment]);

$joined = df_multi_call_without_rights(static function () use ($locationId) {
   return PluginDynamicfieldsHelper::resolveConfiguredValue('Location', $locationId, [
      'attributes' => ['name', 'comment'],
      'separator' => ' - ',
   ]);
});
df_assert_same($locationName . ' - ' . $locationComment, $joined['value'], 'multiple attributes are joined with separator');

$customJoined = df_multi_call_without_rights(static function () use ($locationId) {
   return PluginDynamicfieldsHelper::resolveConfiguredValue('Location', $locationId, [
      'attributes' => ['name', 'comment'],
      'separator' => ' | ',
   ]);
});
df_assert_same($locationName . ' | ' . $locationComment, $customJoined['value'], 'custom separator is applied');

$templated = df_multi_call_without_rights(static function () use ($locationId) {
   return PluginDynamicfieldsHelper::resolveConfiguredValue('Location', $locationId, [
      'attributes' => ['name', 'comment'],
      'template' => '{name} ({comment})',
   ]);
});
df_assert_same($locationName . ' (' . $locationComment . ')', $templated['value'], 'template placeholders are replaced');

$fallback = df_multi_call_without_rights(static function () {
   return PluginDynamicfieldsHelper::resolveConfiguredValue('Location', 999999999, [
      'attributes' => ['name', 'comment'],
      'fallback' => 'N/A',
   ]);
});
df_assert_same('N/A', $fallback['value'], 'fallback is used when item cannot be resolved');

$invalidAttribute = PluginDynamicfieldsHelper::resolveConfiguredValue('Location', $locationId, [
   'attributes' => ['name', 'passwd'],
]);
df_assert_same('', $invalidAttribute['value'], 'invalid attribute in configuration resolves empty');

if (class_exists('PluginDynamicfieldsQuestionExtraDataConfig')) {
   $legacyExtra = PluginDynamicfieldsQuestionExtraDataConfig::jsonDeserialize([
      'source_question_id' => 7,
      'attribute' => 'name',
   ]);
   df_assert_same(['name'], $legacyExtra->getAttributes(), 'GLPI 11 config deserializes legacy attribute');
   df_assert_same('name', $legacyExtra->getAttribute(), 'GLPI 11 config legacy getter works');

   $multiExtra = PluginDynamicfieldsQuestionExtraDataConfig::jsonDeserialize([
      'source_question_id' => 7,
      'attributes' => ['name', 'comment'],
      'separator' => ' | ',
      'fallback' => 'N/A',
      'template' => '{name} ({comment})',
   ]);
   df_assert_same(['name', 'comment'], $multiExtra->getAttributes(), 'GLPI 11 config deserializes multiple attributes');
   df_assert_same(' | ', $multiExtra->getSeparator(), 'GLPI 11 config deserializes separator');
   df_assert_same('N/A', $multiExtra->getFallback(), 'GLPI 11 config deserializes fallback');
   df_assert_same('{name} ({comment})', $multiExtra->getTemplate(), 'GLPI 11 config deserializes template');
   $serializedExtra = $multiExtra->jsonSerialize();
   df_assert_same(['name', 'comment'], $serializedExtra['attributes'] ?? null, 'GLPI 11 config serializes multiple attributes');
   df_assert_same('name', $serializedExtra['attribute'] ?? null, 'GLPI 11 config serializes legacy first attribute');
}

if (class_exists('PluginDynamicfieldsQuestiontype11')) {
   $form = df_create_form_fixture('DF multi feature test ' . bin2hex(random_bytes(4)));
   $questionType = new PluginDynamicfieldsQuestiontype11();

   df_assert_true(
      $questionType->validateExtraDataInput([
         'source_question_id' => $form['source_id'],
         'attributes' => ['name', 'comment'],
         'separator' => ' | ',
         'fallback' => 'N/A',
         'template' => '{name} ({comment})',
         'question_id' => $form['dynamic_id'],
         'forms_sections_id' => $form['section_id'],
      ]),
      'GLPI 11 accepts multi attribute configuration on save'
   );
   df_assert_true(
      $questionType->validateExtraDataInput([
         'source_question_id' => $form['source_id'],
         'attribute' => 'name',
         'question_id' => $form['dynamic_id'],
         'forms_sections_id' => $form['section_id'],
      ]),
      'GLPI 11 keeps legacy attribute configuration valid'
   );
   df_assert_true(
      !$questionType->validateExtraDataInput([
         'source_question_id' => $form['source_id'],
         'attributes' => ['name', 'passwd'],
         'question_id' => $form['dynamic_id'],
         'forms_sections_id' => $form['section_id'],
      ]),
      'GLPI 11 rejects invalid attribute in multi configuration'
   );

   $prepared = $questionType->prepareExtraData([
      'source_question_id' => $form['source_id'],
      'attributes' => ['name', 'comment'],
      'separator' => ' | ',
      'fallback' => 'N/A',
      'template' => '{name} ({comment})',
      'question_id' => $form['dynamic_id'],
      'forms_sections_id' => $form['section_id'],
   ]);
   df_assert_same(['name', 'comment'], $prepared['attributes'], 'GLPI 11 prepared extra data keeps attributes');
   df_assert_same(' | ', $prepared['separator'], 'GLPI 11 prepared extra data keeps separator');
   df_assert_same('N/A', $prepared['fallback'], 'GLPI 11 prepared extra data keeps fallback');
   df_assert_same('{name} ({comment})', $prepared['template'], 'GLPI 11 prepared extra data keeps template');

   df_db()->update('glpi_forms_questions', [
      'extra_data' => json_encode([
         'source_question_id' => $form['source_id'],
         'attributes' => ['name', 'comment'],
         'separator' => ' | ',
         'fallback' => 'N/A',
         'template' => '',
      ]),
   ], ['id' => $form['dynamic_id']]);

   $dynamic = new Question();
   df_assert_true($dynamic->getFromDB($form['dynamic_id']), 'GLPI 11 dynamic question reloaded');

   $_SESSION['glpiID'] = 2;
   $_SESSION['glpiname'] = 'glpi';
   $_SESSION['glpiactive_entity'] = 0;
   $_SESSION['glpiactiveentities'] = [0];
   $_POST['answers'] = [$form['source_id'] => ['item_id' => $locationId]];
   $_REQUEST['answers'] = $_POST['answers'];

   $answer = df_multi_call_without_rights(static function () use ($questionType, $dynamic) {
      return $questionType->prepareEndUserAnswer($dynamic, 'SPOOFED');
   });
   df_assert_same($locationName . ' | ' . $locationComment, $answer, 'GLPI 11 submit recomputes joined attributes server-side');

   unset($_POST['answers'], $_REQUEST['answers']);
   $fallbackAnswer = df_multi_call_without_rights(static function () use ($questionType, $dynamic) {
      return $questionType->prepareEndUserAnswer($dynamic, 'SPOOFED');
   });
   df_assert_same('N/A', $fallbackAnswer, 'GLPI 11 submit applies fallback when source answer is absent');
}

if (class_exists('PluginFormcreatorQuestion') && class_exists('PluginDynamicfieldsField')) {
   $fcFixture = df_create_formcreator_fixture('DF multi Formcreator ' . bin2hex(random_bytes(4)), true);
   $fcLocationName = 'DF FC Multi Location ' . bin2hex(random_bytes(4));
   $fcLocationComment = 'DF FC Multi Comment ' . bin2hex(random_bytes(4));
   $fcLocationId = df_create_location_fixture($fcLocationName, ['comment' => $fcLocationComment]);

   $fcConfig = PluginDynamicfieldsHelper::encodeDynamicFieldConfig([
      'attributes' => ['name', 'comment'],
      'separator' => ' | ',
      'fallback' => 'N/A',
      'template' => '',
   ]);
   df_db()->update(
      'glpi_plugin_dynamicfields_attributeparameters',
      ['values' => $fcConfig],
      ['plugin_formcreator_questions_id' => $fcFixture['dynamic_id'], 'fieldname' => 'attribute']
   );

   $fcQuestion = new PluginFormcreatorQuestion();
   df_assert_true($fcQuestion->getFromDB($fcFixture['dynamic_id']), 'Formcreator dynamic question fixture loaded');
   $fcField = $fcQuestion->getSubField();
   df_assert_true($fcField instanceof PluginDynamicfieldsField, 'Formcreator dynamic field instance loaded');

   $savedInput = $fcField->prepareQuestionInputForSave([
      '_parameters' => [
         'dynamic' => [
            'source_question' => ['values' => (string)$fcFixture['source_id']],
            'attribute' => ['values' => $fcConfig],
         ],
      ],
      'default_values' => 'legacy',
   ]);
   df_assert_true(is_array($savedInput), 'Formcreator multi attribute configuration accepted on save');
   df_assert_same('', $savedInput['default_values'] ?? null, 'Formcreator dynamic field clears default value on save');
   $storedConfig = PluginDynamicfieldsHelper::normalizeDynamicFieldConfig(
      $savedInput['_parameters']['dynamic']['attribute']['values'] ?? ''
   );
   df_assert_same(['name', 'comment'], $storedConfig['attributes'], 'Formcreator saves multiple attributes');
   df_assert_same(' | ', $storedConfig['separator'], 'Formcreator saves custom separator');
   df_assert_same('N/A', $storedConfig['fallback'], 'Formcreator saves fallback');

   $invalidInput = $fcField->prepareQuestionInputForSave([
      '_parameters' => [
         'dynamic' => [
            'source_question' => ['values' => (string)$fcFixture['source_id']],
            'attribute' => ['values' => PluginDynamicfieldsHelper::encodeDynamicFieldConfig([
               'attributes' => ['name', 'passwd'],
            ])],
         ],
      ],
   ]);
   df_assert_same([], $invalidInput, 'Formcreator rejects invalid attribute in multi configuration on save');

   $fcField->parseAnswerValues([
      'formcreator_field_' . $fcFixture['source_id'] => $fcLocationId,
      'formcreator_field_' . $fcFixture['dynamic_id'] => 'SPOOFED',
   ]);
   df_assert_same(
      $fcLocationName . ' | ' . $fcLocationComment,
      $fcField->getValueForDesign(),
      'Formcreator submit recomputes joined attributes server-side'
   );

   $fcField->parseAnswerValues([
      'formcreator_field_' . $fcFixture['dynamic_id'] => 'SPOOFED',
   ]);
   df_assert_same('N/A', $fcField->getValueForDesign(), 'Formcreator submit applies fallback when source answer is absent');
}

echo "MULTIVALUE FEATURE OK\n";
