<?php

require __DIR__ . '/bootstrap.php';

$root = dirname(__DIR__);

$requiredStrings = [
   'Select a question...',
   'Select one or more attributes...',
   'Loading...',
   'Could not load options.',
   'Source question changed. Review the selected attributes.',
   'No compatible source question found before this field.',
   'Attributes loaded.',
   'Search source question...',
   'Attributes to display',
   'Separator',
   'Fallback value',
   'Template (optional)',
   'Attribute policy',
   'All profiles',
   'Allow attributes',
   'Deny attributes',
   'Profile',
   'Itemtype',
   'Save',
];
foreach (['en_GB', 'pt_BR'] as $locale) {
   $po = (string)file_get_contents($root . '/locales/' . $locale . '.po');
   foreach ($requiredStrings as $string) {
      df_assert_true(strpos($po, 'msgid "' . $string . '"') !== false, $locale . ' catalog contains: ' . $string);
   }
}

$ptPo = (string)file_get_contents($root . '/locales/pt_BR.po');
df_assert_true(strpos($ptPo, 'msgid "Loading..."') !== false && strpos($ptPo, 'msgstr "Carregando..."') !== false, 'pt_BR translates loading feedback');
df_assert_true(strpos($ptPo, 'msgid "Attribute policy"') !== false && strpos($ptPo, 'msgstr "Política de atributos"') !== false, 'pt_BR translates attribute policy settings');
df_assert_true(strpos($ptPo, 'msgid "Select a question..."') !== false && strpos($ptPo, 'msgstr "Selecione uma questão..."') !== false, 'pt_BR translates source question placeholder');

$adminTemplate = (string)file_get_contents($root . '/templates/questiontype/administration.html.twig');
foreach (['data-df-source-search', 'data-df-admin-feedback', 'data-df-admin-help', 'data-str-loading', 'data-str-error', 'data-str-source-changed'] as $marker) {
   df_assert_true(strpos($adminTemplate, $marker) !== false, 'GLPI 11 admin template contains ' . $marker);
}

$sourceTemplate = (string)file_get_contents($root . '/templates/questionparameter/dynamic_source_question.html.twig');
foreach (['data-str-loading', 'data-str-error', 'data-str-source-changed'] as $marker) {
   df_assert_true(strpos($sourceTemplate, $marker) !== false, 'Formcreator source template contains ' . $marker);
}

$js11 = (string)file_get_contents($root . '/js/dynamicfields_glpi11.js');
foreach (['getStr(', 'filterSourceOptions(', 'optgroup', 'strLoading', 'strError', 'strSourceChanged', 'dataDfAdminFeedback'] as $marker) {
   $needle = $marker === 'dataDfAdminFeedback' ? 'data-df-admin-feedback' : $marker;
   df_assert_true(strpos($js11, $needle) !== false, 'GLPI 11 JS contains UX marker: ' . $needle);
}

$js10 = (string)file_get_contents($root . '/js/dynamicfields.js');
foreach (['data-str-loading', 'data-str-error', 'data-str-source-changed', 'pluginDynamicfieldsSyncAttributeConfig'] as $marker) {
   df_assert_true(strpos($js10, $marker) !== false, 'Formcreator JS contains UX marker: ' . $marker);
}

$publicJs11 = (string)file_get_contents($root . '/public/js/dynamicfields_glpi11.js');
$publicJs10 = (string)file_get_contents($root . '/public/js/dynamicfields.js');
df_assert_same($js11, $publicJs11, 'public GLPI 11 JS is synchronized');
df_assert_same($js10, $publicJs10, 'public Formcreator JS is synchronized');

echo "I18N UX OK\n";
