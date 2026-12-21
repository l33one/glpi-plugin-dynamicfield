<?php

require __DIR__ . '/bootstrap.php';
df_test_boot();

if (!class_exists('PluginFormcreatorQuestion') || !class_exists('PluginFormcreatorForm')) {
   df_skip('Formcreator 2.13 / GLPI 10 não disponível neste runtime');
}

df_assert_true(class_exists('PluginDynamicfieldsField'), 'Formcreator dynamic field class loads');
df_assert_true(class_exists('PluginDynamicfieldsHelper'), 'dynamic fields helper class loads');
df_assert_true(method_exists('PluginDynamicfieldsField', 'prepareQuestionInputForSave'), 'Formcreator save validation hook exists');
df_assert_true(method_exists('PluginDynamicfieldsField', 'parseAnswerValues'), 'Formcreator answer parsing hook exists');
df_assert_true(method_exists('PluginDynamicfieldsHelper', 'isFormcreatorSourceQuestionCompatible'), 'Formcreator source compatibility helper exists');
df_assert_true(method_exists('PluginDynamicfieldsHelper', 'canViewFormcreatorFormByQuestion'), 'Formcreator form access helper exists');
df_assert_same(['glpiselect', 'dropdown'], PluginDynamicfieldsHelper::SOURCE_FIELDTYPES, 'Formcreator compatible source fieldtypes');

$attrs = PluginDynamicfieldsHelper::getAttributesForItemtype('User');
df_assert_true(isset($attrs['name']), 'Formcreator attribute list exposes User.name');
df_assert_true(!isset($attrs['passwd']) && !isset($attrs['api_token']), 'Formcreator attribute list hides sensitive columns');
df_assert_true(!PluginDynamicfieldsHelper::isAllowedDynamicAttribute('User', 'passwd'), 'Formcreator sensitive attribute rejected');

echo "FORMCREATOR REGRESSION OK\n";
