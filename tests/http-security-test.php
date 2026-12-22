<?php

require __DIR__ . '/http-client.php';
df_test_boot();

if (!class_exists('PluginDynamicfieldsQuestiontype11')) {
   df_skip('endpoints GLPI 11 não disponíveis neste runtime');
}

$baseUrl = df_http_require_env();
$user = getenv('GLPI_TEST_USER');
$pass = getenv('GLPI_TEST_PASS');

$fixture = df_create_form_fixture('DF HTTP security test ' . bin2hex(random_bytes(4)));
$otherFixture = df_create_form_fixture('DF HTTP other test ' . bin2hex(random_bytes(4)));
$locationName = 'DF HTTP Location ' . bin2hex(random_bytes(4));
$locationComment = 'DF HTTP Comment ' . bin2hex(random_bytes(4));
$locationId = df_create_location_fixture($locationName, ['comment' => $locationComment]);
$restricted = df_create_user_fixture('DfTest!123');
$originalPolicy = PluginDynamicfieldsHelper::getAttributePolicyRules();
register_shutdown_function(static function () use ($originalPolicy) {
   PluginDynamicfieldsHelper::saveAttributePolicy($originalPolicy);
});

$admin = df_http_login($baseUrl, $user, $pass);
$ajaxUrl = $baseUrl . '/plugins/dynamicfields/front/ajax.php';
$validHeaders = ['X-Glpi-Csrf-Token: ' . $admin['csrf']];

$configPage = df_http_request($baseUrl . '/plugins/dynamicfields/front/config.form.php', $admin['cookie'], 'GET', null, [], true);
df_assert_same(200, $configPage['status'], 'GLPI 11 config page renders for admin');
df_assert_true(stripos($configPage['body'], 'df-policy-itemtype') !== false, 'GLPI 11 config page renders attribute policy form');
df_assert_true(stripos($configPage['body'], 'name="df_policy_action"') !== false, 'GLPI 11 config page renders policy action form');

$sourceQuestionsUrl = $ajaxUrl . '?action=get_source_questions_glpi11&form_id=' . $fixture['form_id'];

$r = df_http_request($sourceQuestionsUrl, $admin['cookie']);
df_assert_same(403, $r['status'], 'AJAX rejects missing CSRF token');
df_assert_same('invalid_csrf', df_http_json($r)['error'] ?? null, 'missing CSRF returns invalid_csrf');

$r = df_http_request($sourceQuestionsUrl, $admin['cookie'], 'GET', null, ['X-Glpi-Csrf-Token: invalid']);
df_assert_same(403, $r['status'], 'AJAX rejects invalid CSRF token');
df_assert_same('invalid_csrf', df_http_json($r)['error'] ?? null, 'invalid CSRF returns invalid_csrf');

$r = df_http_request($sourceQuestionsUrl, $admin['cookie'], 'GET', null, $validHeaders);
df_assert_same(200, $r['status'], 'AJAX accepts valid CSRF token');
$data = df_http_json($r);
$sourceIds = array_map(static function ($q) { return (int)($q['value'] ?? 0); }, $data['questions'] ?? []);
df_assert_true(in_array($fixture['source_id'], $sourceIds, true), 'valid AJAX lists fixture source question');
$sourceGroups = [];
foreach ($data['questions'] ?? [] as $questionRow) {
   if ((int)($questionRow['value'] ?? 0) === $fixture['source_id']) {
      $sourceGroups[] = (string)($questionRow['group'] ?? '');
   }
}
df_assert_same(['Section'], $sourceGroups, 'valid AJAX returns source question section group');

$attributesUrl = $ajaxUrl . '?action=get_attributes_glpi11&source_question_id=' . $fixture['source_id'];
$r = df_http_request($attributesUrl, $admin['cookie'], 'GET', null, $validHeaders);
df_assert_same(200, $r['status'], 'attributes endpoint accepts valid CSRF');
$attributeNames = array_map(static function ($a) { return (string)($a['value'] ?? ''); }, df_http_json($r)['attributes'] ?? []);
df_assert_true(in_array('name', $attributeNames, true), 'attributes endpoint lists Location.name');

$valueUrl = $ajaxUrl . '?action=get_field_value_glpi11&source_question_id=' . $fixture['source_id']
   . '&attribute=name&items_id=' . $locationId;
$r = df_http_request($valueUrl, $admin['cookie'], 'GET', null, $validHeaders);
df_assert_same(200, $r['status'], 'value endpoint accepts valid request');
$valueData = df_http_json($r);
df_assert_same($locationName, $valueData['value'] ?? null, 'value endpoint resolves the item attribute');

$multiUrl = $ajaxUrl . '?' . http_build_query([
   'action' => 'get_field_value_glpi11',
   'source_question_id' => $fixture['source_id'],
   'attributes' => 'name,comment',
   'separator' => ' | ',
   'items_id' => $locationId,
]);
$r = df_http_request($multiUrl, $admin['cookie'], 'GET', null, $validHeaders);
df_assert_same(200, $r['status'], 'multi attribute endpoint accepts valid request');
df_assert_same($locationName . ' | ' . $locationComment, df_http_json($r)['value'] ?? null, 'multiple attributes and separator are resolved');

$templateUrl = $ajaxUrl . '?' . http_build_query([
   'action' => 'get_field_value_glpi11',
   'source_question_id' => $fixture['source_id'],
   'attributes' => 'name,comment',
   'template' => '{name} ({comment})',
   'items_id' => $locationId,
]);
$r = df_http_request($templateUrl, $admin['cookie'], 'GET', null, $validHeaders);
df_assert_same(200, $r['status'], 'template endpoint accepts valid request');
df_assert_same($locationName . ' (' . $locationComment . ')', df_http_json($r)['value'] ?? null, 'template placeholders are resolved');

$fallbackUrl = $ajaxUrl . '?' . http_build_query([
   'action' => 'get_field_value_glpi11',
   'source_question_id' => $fixture['source_id'],
   'attributes' => 'name',
   'fallback' => 'N/A',
   'items_id' => 999999999,
]);
$r = df_http_request($fallbackUrl, $admin['cookie'], 'GET', null, $validHeaders);
df_assert_same(200, $r['status'], 'fallback endpoint accepts valid request');
df_assert_same('N/A', df_http_json($r)['value'] ?? null, 'fallback is returned when item is missing');

$invalidUrl = $ajaxUrl . '?' . http_build_query([
   'action' => 'get_field_value_glpi11',
   'source_question_id' => $fixture['source_id'],
   'attributes' => 'name,passwd',
   'items_id' => $locationId,
]);
$r = df_http_request($invalidUrl, $admin['cookie'], 'GET', null, $validHeaders);
df_assert_same(403, $r['status'], 'invalid attribute in multi configuration is rejected');

$r = df_http_request($ajaxUrl . '?action=get_field_value_glpi11&source_question_id=' . $fixture['source_id']
   . '&attribute=name&items_id=999999999', $admin['cookie'], 'GET', null, $validHeaders);
df_assert_same(200, $r['status'], 'nonexistent item does not leak errors');
df_assert_same('', df_http_json($r)['value'] ?? null, 'IDOR/nonexistent item returns empty value');

$r = df_http_request($ajaxUrl . '?action=get_field_value_glpi11&source_question_id=' . $fixture['source_id']
   . '&attribute=passwd&items_id=' . $locationId, $admin['cookie'], 'GET', null, $validHeaders);
df_assert_same(403, $r['status'], 'sensitive/PII attribute rejected by AJAX');
df_assert_same('forbidden', df_http_json($r)['error'] ?? null, 'sensitive/PII attribute returns forbidden');

$r = df_http_request($ajaxUrl . '?action=get_field_value_glpi11&source_question_id=' . $fixture['source_id']
   . '&question_id=' . $otherFixture['dynamic_id'] . '&attribute=name&items_id=' . $locationId,
   $admin['cookie'], 'GET', null, $validHeaders);
df_assert_same(404, $r['status'], 'question from another form rejected');

$anonymousCookie = df_http_cookie_file();
$r = df_http_request($valueUrl, $anonymousCookie);
df_assert_true($r['status'] !== 200, 'anonymous request cannot use dynamic field endpoint');

$restrictedSession = df_http_login($baseUrl, $restricted['name'], $restricted['password']);
$restrictedHeaders = ['X-Glpi-Csrf-Token: ' . $restrictedSession['csrf']];
$r = df_http_request($sourceQuestionsUrl, $restrictedSession['cookie'], 'GET', null, $restrictedHeaders);
df_assert_same(403, $r['status'], 'restricted user cannot list source questions of a form');
df_assert_same('forbidden', df_http_json($r)['error'] ?? null, 'restricted user receives forbidden');

$r = df_http_request($attributesUrl, $restrictedSession['cookie'], 'GET', null, $restrictedHeaders);
df_assert_same(403, $r['status'], 'restricted user cannot read designer attributes');

PluginDynamicfieldsHelper::saveAttributePolicy([
   [
      'itemtype' => 'Location',
      'profile_id' => 1,
      'allow' => [],
      'deny' => ['comment'],
   ],
]);

$commentUrl = $ajaxUrl . '?' . http_build_query([
   'action' => 'get_field_value_glpi11',
   'source_question_id' => $fixture['source_id'],
   'attributes' => 'comment',
   'items_id' => $locationId,
]);
$r = df_http_request($commentUrl, $admin['cookie'], 'GET', null, $validHeaders);
df_assert_same(200, $r['status'], 'attribute policy does not affect admin profile');
df_assert_same($locationComment, df_http_json($r)['value'] ?? null, 'admin still resolves denied-for-self-service attribute');

$r = df_http_request($valueUrl, $restrictedSession['cookie'], 'GET', null, $restrictedHeaders);
df_assert_same(200, $r['status'], 'restricted profile can resolve allowed attribute under policy');

$r = df_http_request($commentUrl, $restrictedSession['cookie'], 'GET', null, $restrictedHeaders);
df_assert_same(403, $r['status'], 'restricted profile cannot resolve denied attribute under policy');
df_assert_same('forbidden', df_http_json($r)['error'] ?? null, 'attribute policy denial returns forbidden');

PluginDynamicfieldsHelper::saveAttributePolicy($originalPolicy);
echo "HTTP SECURITY OK\n";
