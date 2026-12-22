<?php

require __DIR__ . '/http-client.php';
df_test_boot();

if (!class_exists('PluginFormcreatorQuestion') || !class_exists('PluginFormcreatorForm')) {
   df_skip('Formcreator 2.13 / GLPI 10 não disponível neste runtime');
}

$baseUrl = df_http_require_url();

$fixture = df_create_formcreator_fixture('DF FC HTTP security test ' . bin2hex(random_bytes(4)));
$publicFixture = df_create_formcreator_fixture('DF FC HTTP public policy test ' . bin2hex(random_bytes(4)), false, 0);
$locationName = 'DF FC Location ' . bin2hex(random_bytes(4));
$locationComment = 'DF FC Comment ' . bin2hex(random_bytes(4));
$locationId = df_create_location_fixture($locationName, ['comment' => $locationComment]);
$adminUser = df_create_user_fixture('DfAdmin!123', 4);
$restricted = df_create_user_fixture('DfTest!123');
$originalPolicy = PluginDynamicfieldsHelper::getAttributePolicyRules();
register_shutdown_function(static function () use ($originalPolicy) {
   PluginDynamicfieldsHelper::saveAttributePolicy($originalPolicy);
});

$admin = df_http_login($baseUrl, $adminUser['name'], $adminUser['password']);
$ajaxUrl = $baseUrl . '/plugins/dynamicfields/front/ajax.php';
$validHeaders = ['X-Glpi-Csrf-Token: ' . $admin['csrf']];

$configPage = df_http_request($baseUrl . '/plugins/dynamicfields/front/config.form.php', $admin['cookie'], 'GET', null, [], true);
df_assert_same(200, $configPage['status'], 'Formcreator config page renders for admin');
df_assert_true(stripos($configPage['body'], 'df-policy-itemtype') !== false, 'Formcreator config page renders attribute policy form');
df_assert_true(stripos($configPage['body'], 'name="df_policy_action"') !== false, 'Formcreator config page renders policy action form');

$attributesUrl = $ajaxUrl . '?action=get_attributes&source_question_id=' . $fixture['source_id'];

$r = df_http_request($attributesUrl, $admin['cookie']);
df_assert_same(403, $r['status'], 'Formcreator AJAX rejects missing CSRF token');
df_assert_same('invalid_csrf', df_http_json($r)['error'] ?? null, 'Formcreator missing CSRF returns invalid_csrf');

$r = df_http_request($attributesUrl, $admin['cookie'], 'GET', null, ['X-Glpi-Csrf-Token: invalid']);
df_assert_same(403, $r['status'], 'Formcreator AJAX rejects invalid CSRF token');
df_assert_same('invalid_csrf', df_http_json($r)['error'] ?? null, 'Formcreator invalid CSRF returns invalid_csrf');

$r = df_http_request($attributesUrl, $admin['cookie'], 'GET', null, $validHeaders);
df_assert_same(200, $r['status'], 'Formcreator attributes endpoint accepts valid CSRF');
df_assert_true(stripos($r['body'], 'data-df-attribute-select') !== false, 'Formcreator attributes endpoint renders attribute selector');
df_assert_true(stripos($r['body'], 'data-df-separator') !== false, 'Formcreator attributes endpoint renders separator field');

$valueUrl = $ajaxUrl . '?action=get_field_value&source_question_id=' . $fixture['source_id']
   . '&attribute=name&items_id=' . $locationId;
$r = df_http_request($valueUrl, $admin['cookie'], 'GET', null, $validHeaders);
df_assert_same(200, $r['status'], 'Formcreator value endpoint accepts valid request');
$valueData = df_http_json($r);
df_assert_same($locationName, $valueData['value'] ?? null, 'Formcreator value endpoint resolves item attribute');

$multiUrl = $ajaxUrl . '?' . http_build_query([
   'action' => 'get_field_value',
   'source_question_id' => $fixture['source_id'],
   'attributes' => 'name,comment',
   'separator' => ' | ',
   'items_id' => $locationId,
]);
$r = df_http_request($multiUrl, $admin['cookie'], 'GET', null, $validHeaders);
df_assert_same(200, $r['status'], 'Formcreator multi attribute endpoint accepts valid request');
df_assert_same($locationName . ' | ' . $locationComment, df_http_json($r)['value'] ?? null, 'Formcreator multiple attributes and separator are resolved');

$templateUrl = $ajaxUrl . '?' . http_build_query([
   'action' => 'get_field_value',
   'source_question_id' => $fixture['source_id'],
   'attributes' => 'name,comment',
   'template' => '{name} ({comment})',
   'items_id' => $locationId,
]);
$r = df_http_request($templateUrl, $admin['cookie'], 'GET', null, $validHeaders);
df_assert_same(200, $r['status'], 'Formcreator template endpoint accepts valid request');
df_assert_same($locationName . ' (' . $locationComment . ')', df_http_json($r)['value'] ?? null, 'Formcreator template placeholders are resolved');

$fallbackUrl = $ajaxUrl . '?' . http_build_query([
   'action' => 'get_field_value',
   'source_question_id' => $fixture['source_id'],
   'attributes' => 'name',
   'fallback' => 'N/A',
   'items_id' => 999999999,
]);
$r = df_http_request($fallbackUrl, $admin['cookie'], 'GET', null, $validHeaders);
df_assert_same(200, $r['status'], 'Formcreator fallback endpoint accepts valid request');
df_assert_same('N/A', df_http_json($r)['value'] ?? null, 'Formcreator fallback is returned when item is missing');

$invalidUrl = $ajaxUrl . '?' . http_build_query([
   'action' => 'get_field_value',
   'source_question_id' => $fixture['source_id'],
   'attributes' => 'name,passwd',
   'items_id' => $locationId,
]);
$r = df_http_request($invalidUrl, $admin['cookie'], 'GET', null, $validHeaders);
df_assert_same(403, $r['status'], 'Formcreator invalid attribute in multi configuration is rejected');

$r = df_http_request($ajaxUrl . '?action=get_field_value&source_question_id=' . $fixture['source_id']
   . '&attribute=name&items_id=999999999', $admin['cookie'], 'GET', null, $validHeaders);
df_assert_same(200, $r['status'], 'Formcreator nonexistent item does not leak errors');
df_assert_same('', df_http_json($r)['value'] ?? null, 'Formcreator IDOR/nonexistent item returns empty value');

$r = df_http_request($ajaxUrl . '?action=get_field_value&source_question_id=' . $fixture['source_id']
   . '&attribute=passwd&items_id=' . $locationId, $admin['cookie'], 'GET', null, $validHeaders);
df_assert_same(403, $r['status'], 'Formcreator sensitive/PII attribute rejected by AJAX');
df_assert_same('forbidden', df_http_json($r)['error'] ?? null, 'Formcreator sensitive/PII attribute returns forbidden');

$r = df_http_request($ajaxUrl . '?action=get_field_value&source_question_id=' . $fixture['source_id']
   . '&question_id=999999999&attribute=name&items_id=' . $locationId,
   $admin['cookie'], 'GET', null, $validHeaders);
df_assert_same(404, $r['status'], 'Formcreator unknown question rejected');

$anonymousCookie = df_http_cookie_file();
$r = df_http_request($valueUrl, $anonymousCookie);
df_assert_true($r['status'] !== 200, 'Formcreator anonymous request cannot use dynamic field endpoint');

$restrictedSession = df_http_login($baseUrl, $restricted['name'], $restricted['password']);
$restrictedHeaders = ['X-Glpi-Csrf-Token: ' . $restrictedSession['csrf']];
$r = df_http_request($attributesUrl, $restrictedSession['cookie'], 'GET', null, $restrictedHeaders);
df_assert_same(403, $r['status'], 'Formcreator restricted user cannot read designer attributes');

$r = df_http_request($valueUrl, $restrictedSession['cookie'], 'GET', null, $restrictedHeaders);
df_assert_same(403, $r['status'], 'Formcreator restricted user cannot resolve field value');

PluginDynamicfieldsHelper::saveAttributePolicy([
   [
      'itemtype' => 'Location',
      'profile_id' => 1,
      'allow' => [],
      'deny' => ['comment'],
   ],
]);

$commentUrl = $ajaxUrl . '?' . http_build_query([
   'action' => 'get_field_value',
   'source_question_id' => $publicFixture['source_id'],
   'attributes' => 'comment',
   'items_id' => $locationId,
]);
$r = df_http_request($commentUrl, $admin['cookie'], 'GET', null, $validHeaders);
df_assert_same(200, $r['status'], 'Formcreator attribute policy does not affect admin profile');
df_assert_same($locationComment, df_http_json($r)['value'] ?? null, 'Formcreator admin still resolves denied-for-self-service attribute');

$publicNameUrl = $ajaxUrl . '?' . http_build_query([
   'action' => 'get_field_value',
   'source_question_id' => $publicFixture['source_id'],
   'attributes' => 'name',
   'items_id' => $locationId,
]);
$r = df_http_request($publicNameUrl, $restrictedSession['cookie'], 'GET', null, $restrictedHeaders);
df_assert_same(200, $r['status'], 'Formcreator restricted profile can resolve allowed attribute under policy');

$r = df_http_request($commentUrl, $restrictedSession['cookie'], 'GET', null, $restrictedHeaders);
df_assert_same(403, $r['status'], 'Formcreator restricted profile cannot resolve denied attribute under policy');
df_assert_same('forbidden', df_http_json($r)['error'] ?? null, 'Formcreator attribute policy denial returns forbidden');

PluginDynamicfieldsHelper::saveAttributePolicy($originalPolicy);
echo "FORMCREATOR HTTP SECURITY OK\n";
