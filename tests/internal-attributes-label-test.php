<?php

// Regression tests for issues #16 (raw/internal attribute names in the
// editor, no default block for internal attributes) and #17 (untitled
// dynamic question has no accessible name).

require __DIR__ . '/bootstrap.php';
df_test_boot();

// --- Friendly labels (issue #16) -------------------------------------------

df_assert_same('User', PluginDynamicfieldsHelper::humanizeAttributeName('users_id'), 'humanize users_id');
df_assert_same('Location', PluginDynamicfieldsHelper::humanizeAttributeName('locations_id'), 'humanize locations_id');
df_assert_same('Category', PluginDynamicfieldsHelper::humanizeAttributeName('categories_id'), 'humanize categories_id');
df_assert_same('User Tech', PluginDynamicfieldsHelper::humanizeAttributeName('users_id_tech'), 'humanize users_id_tech');
df_assert_same('Date Creation', PluginDynamicfieldsHelper::humanizeAttributeName('date_creation'), 'humanize date_creation');
df_assert_same('Date Modified', PluginDynamicfieldsHelper::humanizeAttributeName('date_mod'), 'humanize date_mod');
df_assert_same('UUID', PluginDynamicfieldsHelper::humanizeAttributeName('uuid'), 'humanize uuid');
df_assert_same('Ticket TCO', PluginDynamicfieldsHelper::humanizeAttributeName('ticket_tco'), 'humanize ticket_tco');
df_assert_same('Contact Number', PluginDynamicfieldsHelper::humanizeAttributeName('contact_num'), 'humanize contact_num');
df_assert_same('Name', PluginDynamicfieldsHelper::humanizeAttributeName('name'), 'humanize name');
df_assert_same('Complete name', PluginDynamicfieldsHelper::humanizeAttributeName('completename'), 'humanize completename');

df_assert_same(
   'User (users_id)',
   PluginDynamicfieldsHelper::formatAttributeLabel('users_id'),
   'raw fallback label keeps the column as secondary reference'
);
df_assert_same(
   'Serial number (serial)',
   PluginDynamicfieldsHelper::formatAttributeLabel('serial', 'Serial number'),
   'search-option label keeps the column as secondary reference'
);
df_assert_same(
   'Name (name)',
   PluginDynamicfieldsHelper::formatAttributeLabel('name', 'Name'),
   'label equal to the column, up to case, still gets the reference'
);
df_assert_same(
   'Town (town)',
   PluginDynamicfieldsHelper::formatAttributeLabel('town', 'town'),
   'raw column label is humanized'
);
df_assert_same(
   'Location (locations_id)',
   PluginDynamicfieldsHelper::formatAttributeLabel('locations_id', 'Location (locations_id)'),
   'column reference is not duplicated'
);
df_assert_same(
   'User',
   PluginDynamicfieldsHelper::getAttributeDisplayLabel('', 'users_id'),
   'plain display label has no column suffix'
);

// --- Internal classification (issue #16) -----------------------------------

foreach (['is_dynamic', 'uuid', 'ticket_tco', 'contact_num', 'date_creation', 'date_mod', 'users_id_lastupdater', 'is_helpdesk_visible'] as $internal) {
   df_assert_true(PluginDynamicfieldsHelper::isInternalAttribute($internal), 'internal attribute: ' . $internal);
}
foreach (['name', 'serial', 'comment', 'website', 'users_id', 'locations_id'] as $common) {
   df_assert_true(!PluginDynamicfieldsHelper::isInternalAttribute($common), 'common attribute is not internal: ' . $common);
}

// --- Accessible name for untitled questions (issue #17) --------------------

df_assert_same(
   'Serial number',
   PluginDynamicfieldsHelper::buildAccessibleQuestionName('  ', ['Serial number']),
   'untitled question falls back to the attribute label'
);
df_assert_same(
   'Name, Serial number',
   PluginDynamicfieldsHelper::buildAccessibleQuestionName('', ['Name', 'Serial number', 'Name']),
   'untitled multi-attribute question joins unique labels'
);
df_assert_same(
   'My title',
   PluginDynamicfieldsHelper::buildAccessibleQuestionName('My title', ['Name']),
   'question title wins over the attribute label'
);
df_assert_same(
   'Dynamic field',
   PluginDynamicfieldsHelper::buildAccessibleQuestionName('', []),
   'no title and no attribute falls back to the question type name'
);

// --- Default block and explicit release through the policy (issue #16) -----

$originalPolicy = PluginDynamicfieldsHelper::getAttributePolicyRules();
register_shutdown_function(static function () use ($originalPolicy) {
   PluginDynamicfieldsHelper::saveAttributePolicy($originalPolicy);
});

// Pick an internal attribute that is actually in the base catalog of some
// itemtype (search options differ per itemtype/GLPI version), plus a common
// attribute of the same itemtype.
$itemtype = '';
$internalAttribute = '';
$commonAttribute = '';
foreach (['Computer', 'Ticket', 'User', 'Location'] as $candidateItemtype) {
   $catalog = PluginDynamicfieldsHelper::getBaseAttributesForItemtype($candidateItemtype, true);
   foreach (PluginDynamicfieldsHelper::INTERNAL_COLUMNS as $candidate) {
      if (isset($catalog[$candidate]) && isset($catalog['name'])) {
         $itemtype = $candidateItemtype;
         $internalAttribute = $candidate;
         $commonAttribute = 'name';
         break 2;
      }
   }
}
if ($itemtype === '') {
   PluginDynamicfieldsHelper::saveAttributePolicy($originalPolicy);
   df_skip('no internal attribute in the base catalog of the probed itemtypes');
}

// No policy: internal blocked everywhere, common attribute available, and
// editor labels carry the column reference.
PluginDynamicfieldsHelper::saveAttributePolicy([]);
$_SESSION['glpiactiveprofile'] = ['id' => 1];
PluginDynamicfieldsHelper::resetAttributeCache();

$baseDefault = PluginDynamicfieldsHelper::getBaseAttributesForItemtype($itemtype);
df_assert_true(!isset($baseDefault[$internalAttribute]), 'base catalog excludes internal attribute by default: ' . $internalAttribute);
$baseCatalog = PluginDynamicfieldsHelper::getBaseAttributesForItemtype($itemtype, true);
df_assert_true(isset($baseCatalog[$internalAttribute]), 'policy catalog can reference internal attribute: ' . $internalAttribute);
df_assert_true(
   strpos((string)($baseCatalog[$commonAttribute] ?? ''), '(' . $commonAttribute . ')') !== false,
   'editor label carries the column reference: ' . $commonAttribute
);

$attributes = PluginDynamicfieldsHelper::getAttributesForItemtype($itemtype);
df_assert_true(isset($attributes[$commonAttribute]), 'common attribute available without policy: ' . $commonAttribute);
df_assert_true(!isset($attributes[$internalAttribute]), 'internal attribute hidden without policy: ' . $internalAttribute);
df_assert_true(!PluginDynamicfieldsHelper::isAllowedDynamicAttribute($itemtype, $internalAttribute), 'internal attribute rejected without policy');
df_assert_true(!PluginDynamicfieldsHelper::isAttributeAllowedByPolicy($itemtype, $internalAttribute, 1), 'policy check blocks internal attribute by default');
$resolved = PluginDynamicfieldsHelper::resolveAttributeValue($itemtype, 1, $internalAttribute);
df_assert_same('', $resolved['value'], 'internal attribute value is not resolved by default');

// Explicit global allow releases the internal attribute; a sensitive column
// listed in the same allow rule stays blocked.
PluginDynamicfieldsHelper::saveAttributePolicy([
   [
      'itemtype' => $itemtype,
      'profile_id' => 0,
      'allow' => [$internalAttribute, $commonAttribute, 'passwd'],
      'deny' => [],
   ],
]);
PluginDynamicfieldsHelper::resetAttributeCache();

df_assert_true(PluginDynamicfieldsHelper::isAttributeAllowedByPolicy($itemtype, $internalAttribute, 1), 'global allow releases internal attribute');
df_assert_true(PluginDynamicfieldsHelper::isAllowedDynamicAttribute($itemtype, $internalAttribute), 'released internal attribute is allowed');
$attributes = PluginDynamicfieldsHelper::getAttributesForItemtype($itemtype);
df_assert_true(isset($attributes[$internalAttribute]), 'released internal attribute is listed in the editor');
df_assert_true(isset($attributes[$commonAttribute]), 'allow rule keeps listed common attribute');
df_assert_true(!PluginDynamicfieldsHelper::isAttributeAllowedByPolicy($itemtype, 'passwd', 1), 'sensitive column is never released by an allow rule');
df_assert_true(!PluginDynamicfieldsHelper::isAllowedDynamicAttribute($itemtype, 'passwd'), 'sensitive column stays rejected when allow-listed');

// Profile-only allow releases it only for that profile.
PluginDynamicfieldsHelper::saveAttributePolicy([
   [
      'itemtype' => $itemtype,
      'profile_id' => 1,
      'allow' => [$internalAttribute, $commonAttribute],
      'deny' => [],
   ],
]);
$_SESSION['glpiactiveprofile'] = ['id' => 1];
PluginDynamicfieldsHelper::resetAttributeCache();
df_assert_true(PluginDynamicfieldsHelper::isAllowedDynamicAttribute($itemtype, $internalAttribute), 'profile allow releases internal attribute for that profile');

$_SESSION['glpiactiveprofile'] = ['id' => 4];
PluginDynamicfieldsHelper::resetAttributeCache();
df_assert_true(!PluginDynamicfieldsHelper::isAllowedDynamicAttribute($itemtype, $internalAttribute), 'profile allow does not release internal attribute for other profiles');
df_assert_true(PluginDynamicfieldsHelper::isAllowedDynamicAttribute($itemtype, $commonAttribute), 'common attribute stays available for other profiles');

// Deny wins over an explicit allow.
PluginDynamicfieldsHelper::saveAttributePolicy([
   [
      'itemtype' => $itemtype,
      'profile_id' => 0,
      'allow' => [$internalAttribute, $commonAttribute],
      'deny' => [],
   ],
   [
      'itemtype' => $itemtype,
      'profile_id' => 1,
      'allow' => [],
      'deny' => [$internalAttribute],
   ],
]);
$_SESSION['glpiactiveprofile'] = ['id' => 1];
PluginDynamicfieldsHelper::resetAttributeCache();
df_assert_true(!PluginDynamicfieldsHelper::isAllowedDynamicAttribute($itemtype, $internalAttribute), 'deny rule wins over explicit allow');

$_SESSION['glpiactiveprofile'] = ['id' => 4];
PluginDynamicfieldsHelper::resetAttributeCache();
df_assert_true(PluginDynamicfieldsHelper::isAllowedDynamicAttribute($itemtype, $internalAttribute), 'global allow still releases internal attribute for other profiles');

PluginDynamicfieldsHelper::saveAttributePolicy($originalPolicy);
echo "INTERNAL ATTRIBUTES LABEL OK\n";
