<?php

require __DIR__ . '/bootstrap.php';
df_test_boot();

$originalPolicy = PluginDynamicfieldsHelper::getAttributePolicyRules();
register_shutdown_function(static function () use ($originalPolicy) {
   PluginDynamicfieldsHelper::saveAttributePolicy($originalPolicy);
});

PluginDynamicfieldsHelper::saveAttributePolicy([
   [
      'itemtype' => 'Location',
      'profile_id' => 0,
      'allow' => [],
      'deny' => ['comment'],
   ],
   [
      'itemtype' => 'Location',
      'profile_id' => 1,
      'allow' => ['name', 'comment', 'address'],
      'deny' => [],
   ],
]);

$_SESSION['glpiactiveprofile'] = ['id' => 1];
PluginDynamicfieldsHelper::resetAttributeCache();

$selfServiceAttributes = PluginDynamicfieldsHelper::getAttributesForItemtype('Location');
df_assert_true(isset($selfServiceAttributes['name']), 'profile allowlist keeps allowed attribute: name');
df_assert_true(isset($selfServiceAttributes['address']), 'profile allowlist keeps allowed attribute: address');
df_assert_true(!isset($selfServiceAttributes['town']), 'profile allowlist hides attribute outside allowlist: town');
df_assert_true(!isset($selfServiceAttributes['comment']), 'global denylist wins over profile allowlist: comment');
df_assert_true(PluginDynamicfieldsHelper::isAllowedDynamicAttribute('Location', 'name'), 'policy allows name for Self-Service');
df_assert_true(!PluginDynamicfieldsHelper::isAllowedDynamicAttribute('Location', 'comment'), 'policy denies comment for Self-Service');
df_assert_true(!PluginDynamicfieldsHelper::isAllowedDynamicAttribute('Location', 'town'), 'policy denies town for Self-Service');
df_assert_true(!PluginDynamicfieldsHelper::isAllowedDynamicAttribute('Location', 'passwd'), 'default sensitive denylist still applies');

$_SESSION['glpiactiveprofile'] = ['id' => 4];
PluginDynamicfieldsHelper::resetAttributeCache();

$adminAttributes = PluginDynamicfieldsHelper::getAttributesForItemtype('Location');
df_assert_true(isset($adminAttributes['name']), 'global allowlist does not block admin name');
df_assert_true(isset($adminAttributes['town']), 'profile-specific allowlist does not restrict admin profile');
df_assert_true(!isset($adminAttributes['comment']), 'global denylist applies to admin too');

$normalized = PluginDynamicfieldsHelper::normalizeAttributePolicy([
   [
      'itemtype' => 'Location',
      'profile_id' => '1',
      'allow' => ['Name', 'comment', 'name'],
      'deny' => ['Town'],
   ],
   [
      'itemtype' => '',
      'allow' => ['name'],
   ],
]);
df_assert_same(1, count($normalized), 'policy normalization drops empty rules');
df_assert_same(['name', 'comment'], $normalized[0]['allow'] ?? null, 'policy normalization lowercases and deduplicates allow list');
df_assert_same(['town'], $normalized[0]['deny'] ?? null, 'policy normalization lowercases deny list');

PluginDynamicfieldsHelper::saveAttributePolicy($originalPolicy);
echo "ATTRIBUTE POLICY OK\n";
