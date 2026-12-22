<?php
/*
 * -------------------------------------------------------------------------
 *  GLPI Plugin "Campos Dinâmicos Formulário" (dynamicfields)
 *  -------------------------------------------------------------------------
 *  Helper class: shared utilities for the plugin.
 *
 *  Responsibilities:
 *   - List the compatible "source questions" of a form (questions of type
 *     "GLPI object" or "Dropdown" placed before the current one).
 *   - List the displayable attributes of an itemtype (raw columns of its
 *     main table, excluding sensitive columns such as passwords/tokens and,
 *     by default, internal columns; see INTERNAL_COLUMNS below).
 *   - Resolve the value of an attribute for a given item (the runtime
 *     computation used by front/ajax.php?action=get_field_value).
 *  -------------------------------------------------------------------------
 *  LICENSE: GPL-2.0+
 *  -------------------------------------------------------------------------
 */

if (!defined('GLPI_ROOT')) {
   die("Sorry. You can't access this file directly");
}

class PluginDynamicfieldsHelper extends CommonDBTM
{
   /**
    * Column names that must never be exposed as "attribute to display".
    * Covers credentials/tokens and common PII/internal fields.
    *
    * @var array
    */
   const SENSITIVE_COLUMNS = [
      'passwd',
      'password',
      'password_forget_token',
      'api_token',
      'cookie_token',
      'session_token',
      'glpiauthsecret',
      'pin',
      'personal_token',
      'personal_token_date',
      'api_token_date',
      'cookie_token_date',
      'authtoken',
      'auth_token',
      'sync_token',
      'user_token',
      'token',
      '2fa_secret',
      'two_factor_secret',
      'registration_number',
      'phone',
      'phone2',
      'mobile',
      'picture',
      'begin_date',
      'end_date',
      'authtype',
      'auths_id',
      'sync_field',
      'last_login',
   ];

   /**
    * Column names that are never useful to display (technical/system).
    *
    * @var array
    */
   const SYSTEM_COLUMNS = [
      'id',
      'entities_id',
      'is_recursive',
      'is_deleted',
      'is_template',
      'template',
   ];

   /**
    * Internal/technical columns blocked by default (issue #16).
    *
    * Unlike SENSITIVE_COLUMNS and SYSTEM_COLUMNS, which can never be
    * exposed, an internal column can be released explicitly: it becomes
    * available only when an attribute-policy allow rule for the itemtype
    * (global, profile_id 0, or for the active profile) lists it. Deny rules
    * still win, and allow rules remain restrictive, so releasing an
    * internal column means listing it together with every other attribute
    * that must stay available. The legacy attribute_allowlist setting does
    * not release internal columns; only the attribute policy does.
    *
    * Common legitimate display attributes (name, serial, comment, website,
    * users_id, locations_id, ...) are intentionally not listed here.
    * is_helpdesk_visible is a dropdown administration flag, contact_num is
    * a contact identifier/number, and the *_cache columns hold serialized
    * tree data, so they are internal too.
    *
    * @var array
    */
   const INTERNAL_COLUMNS = [
      'is_dynamic',
      'uuid',
      'ticket_tco',
      'contact_num',
      'date_creation',
      'date_mod',
      'users_id_lastupdater',
      'is_helpdesk_visible',
      'ancestors_cache',
      'sons_cache',
   ];

   public static function isInternalAttribute(string $attribute): bool {
      return in_array(strtolower(trim($attribute)), self::INTERNAL_COLUMNS, true);
   }

   /**
    * Question fieldtypes that can be used as a source for a dynamic field.
    * "glpiselect" = GLPI object, "dropdown" = Dropdown.
    *
    * @var array
    */
   const SOURCE_FIELDTYPES = ['glpiselect', 'dropdown'];

   const DEFAULT_SEPARATOR = ' - ';

   private static $attributesCache = [];

   private static $baseAttributesCache = [];

   private static $allowlistCache = [];

   private static $policyCache = null;

   /**
    * Get the list of questions of the same form that can be used as the
    * source of a dynamic field. All questions of type "GLPI object" or
    * "Dropdown" of the form are returned, ordered by their visual position
    * in the form (section order, then row, then column).
    *
    * @param int $questionId id of the dynamic field question
    * @return array source_question_id => "[Itemtype] Question name"
    */
   public static function getCompatibleSourceQuestions(int $questionId, ?PluginFormcreatorQuestion $question = null): array {
      global $DB;

      $options = [];

      // When the question is not saved yet (questionId 0), the caller passes
      // the (unsaved) question object carrying its section; otherwise we load
      // the persisted question.
      if ($question === null) {
         $question = new PluginFormcreatorQuestion();
         if (!$question->getFromDB($questionId)) {
            return $options;
         }
      }

      // Find all the sections of the form the question belongs to
      $section = new PluginFormcreatorSection();
      if (!$section->getFromDB($question->fields['plugin_formcreator_sections_id'])) {
         return $options;
      }
      $sectionIds = [];
      $sections   = (new PluginFormcreatorSection())->getSectionsFromForm($section->fields['plugin_formcreator_forms_id']);
      $sectionOrder = [];
      foreach ($sections as $s) {
         $sectionIds[]           = $s->getID();
         $sectionOrder[$s->getID()] = count($sectionOrder);
      }
      if (count($sectionIds) === 0) {
         return $options;
      }

      $rows = $DB->request([
         'FROM'  => PluginFormcreatorQuestion::getTable(),
         'WHERE' => [
            'plugin_formcreator_sections_id' => $sectionIds,
            'fieldtype'                      => self::SOURCE_FIELDTYPES,
         ],
         'ORDER' => 'id ASC',
      ]);

      $candidates = [];
      foreach ($rows as $row) {
         $source = new PluginFormcreatorQuestion();
         $source->getFromDB($row['id']);
         $itemtype = self::getItemtypeForQuestion($source);
         if ($itemtype === '' || !class_exists($itemtype)) {
            continue;
         }
         if (!is_subclass_of($itemtype, CommonDBTM::class)) {
            continue;
         }
         $itemtypeLabel = call_user_func([$itemtype, 'getTypeName'], 1);
         $candidates[$row['id']] = [
            'label'        => sprintf('[%s] %s', $itemtypeLabel, $row['name']),
            'sectionOrder' => (int)($sectionOrder[$row['plugin_formcreator_sections_id']] ?? 0),
            'row'          => (int)($row['row'] ?? 0),
            'col'          => (int)($row['col'] ?? 0),
         ];
      }

      // Sort by visual position in the form: section order, then row, then column.
      uasort($candidates, static function (array $a, array $b): int {
         return [$a['sectionOrder'], $a['row'], $a['col']] <=> [$b['sectionOrder'], $b['row'], $b['col']];
      });

      foreach ($candidates as $id => $info) {
         $options[(string)$id] = $info['label'];
      }

      return $options;
   }

   /**
    * Get the itemtype managed by a formcreator question.
    *
    * @param PluginFormcreatorQuestion $question
    * @return string itemtype class name, empty string if none
    */
   public static function getItemtypeForQuestion(PluginFormcreatorQuestion $question): string {
      $itemtype = $question->fields['itemtype'] ?? '';
      if (is_array($itemtype)) {
         $itemtype = json_encode($itemtype);
      }
      if (is_string($itemtype) && strlen($itemtype) > 0 && $itemtype[0] === '{') {
         // Legacy storage: itemtype embedded in JSON (old "fields" type)
         $decoded = json_decode($itemtype, true);
         if (is_array($decoded) && isset($decoded['itemtype'])) {
            $itemtype = $decoded['itemtype'];
         }
      }
      $itemtype = trim((string)$itemtype);
      if ($itemtype === '' || !class_exists($itemtype)) {
         return '';
      }
      return $itemtype;
   }

   /**
    * Get the displayable attributes of an itemtype.
    *
    * Raw columns of the itemtype main table, excluding sensitive and system
    * columns. When the itemtype has no search options (or the itemtype is a
    * CommonDBTM without rawSearchOptions), falls back to the table columns.
    *
    * @param string $itemtype
    * @return array attribute => human readable label
    */
   private static function sanitizeDynamicConfigText($value, int $maxLength, string $default): string {
      if (!is_scalar($value)) {
         return $default;
      }
      $value = preg_replace('/[\x00-\x1F\x7F]/u', '', (string)$value);
      if ($value === null) {
         $value = '';
      }
      if (function_exists('mb_substr')) {
         return mb_substr($value, 0, $maxLength, 'UTF-8');
      }
      return substr($value, 0, $maxLength);
   }

   public static function normalizeDynamicFieldConfig($raw): array {
      if (is_string($raw)) {
         $trimmed = trim($raw);
         if ($trimmed !== '' && $trimmed[0] === '{') {
            $decoded = json_decode($trimmed, true);
            $raw = is_array($decoded) ? $decoded : [];
         } elseif ($trimmed !== '') {
            $raw = ['attribute' => $trimmed];
         } else {
            $raw = [];
         }
      }
      if (!is_array($raw)) {
         $raw = [];
      }

      $sourceQuestionId = (int)($raw['source_question_id'] ?? 0);
      $candidates = [];
      if (isset($raw['attributes'])) {
         if (is_array($raw['attributes'])) {
            $candidates = $raw['attributes'];
         } elseif (is_string($raw['attributes'])) {
            $candidates = preg_split('/[\s,;]+/', $raw['attributes']) ?: [];
         }
      }
      if (empty($candidates) && isset($raw['attribute'])) {
         if (is_array($raw['attribute'])) {
            $candidates = $raw['attribute'];
         } elseif (is_string($raw['attribute'])) {
            $candidates = preg_split('/[\s,;]+/', $raw['attribute']) ?: [];
         } else {
            $candidates = [$raw['attribute']];
         }
      }

      $attributes = [];
      foreach ($candidates as $candidate) {
         if (!is_scalar($candidate)) {
            continue;
         }
         $candidate = strtolower(trim((string)$candidate));
         if ($candidate === '') {
            continue;
         }
         $attributes[] = $candidate;
      }
      $attributes = array_values(array_unique($attributes));
      if (count($attributes) > 20) {
         $attributes = array_slice($attributes, 0, 20);
      }

      $separatorRaw = array_key_exists('separator', $raw) ? $raw['separator'] : self::DEFAULT_SEPARATOR;
      $separator = self::sanitizeDynamicConfigText($separatorRaw, 50, self::DEFAULT_SEPARATOR);
      $fallback = self::sanitizeDynamicConfigText($raw['fallback'] ?? '', 500, '');
      $template = self::sanitizeDynamicConfigText($raw['template'] ?? '', 500, '');

      return [
         'source_question_id' => $sourceQuestionId,
         'attribute'          => $attributes[0] ?? '',
         'attributes'         => $attributes,
         'separator'          => $separator,
         'fallback'           => $fallback,
         'template'           => $template,
      ];
   }

   public static function encodeDynamicFieldConfig(array $config): string {
      $config = self::normalizeDynamicFieldConfig($config);
      if (
         count($config['attributes']) === 1
         && $config['separator'] === self::DEFAULT_SEPARATOR
         && $config['fallback'] === ''
         && $config['template'] === ''
      ) {
         return (string)$config['attributes'][0];
      }
      $payload = [
         'attributes' => $config['attributes'],
         'separator'  => $config['separator'],
         'fallback'   => $config['fallback'],
         'template'   => $config['template'],
      ];
      $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
      return $encoded === false ? '' : $encoded;
   }

   public static function areAllowedDynamicAttributes(string $itemtype, array $attributes): bool {
      if (empty($attributes)) {
         return false;
      }
      foreach ($attributes as $attribute) {
         if (!self::isAllowedDynamicAttribute($itemtype, (string)$attribute)) {
            return false;
         }
      }
      return true;
   }

   public static function resolveConfiguredValue(string $itemtype, $itemsId, array $config): array {
      $empty = ['value' => '', 'display' => ''];
      $config = self::normalizeDynamicFieldConfig($config);
      $attributes = $config['attributes'];
      if (empty($attributes) || !self::areAllowedDynamicAttributes($itemtype, $attributes)) {
         return $empty;
      }

      $fallback = (string)$config['fallback'];
      $fallbackResult = $fallback !== '' ? ['value' => $fallback, 'display' => $fallback] : $empty;
      if ($itemsId === '' || $itemsId === null || $itemsId == '0') {
         return $fallbackResult;
      }

      $values = [];
      $hasValue = false;
      foreach ($attributes as $attribute) {
         $resolved = self::resolveAttributeValue($itemtype, $itemsId, (string)$attribute);
         $value = (string)($resolved['value'] ?? '');
         $values[$attribute] = $value;
         if (trim($value) !== '') {
            $hasValue = true;
         }
      }
      if (!$hasValue) {
         return $fallbackResult;
      }

      $template = (string)$config['template'];
      if ($template !== '') {
         $out = $template;
         foreach ($values as $attribute => $value) {
            $out = str_replace('{' . $attribute . '}', $value, $out);
         }
         if (trim($out) === '') {
            return $fallbackResult;
         }
         return ['value' => $out, 'display' => $out];
      }

      $parts = [];
      foreach ($values as $value) {
         if (trim($value) !== '') {
            $parts[] = $value;
         }
      }
      $out = implode((string)$config['separator'], $parts);
      if (trim($out) === '') {
         return $fallbackResult;
      }
      return ['value' => $out, 'display' => $out];
   }

   /**
    * @return array{source_question_id:int,attribute:string,attributes:array<int,string>,separator:string,fallback:string,template:string,itemtype:string}
    */
   public static function getGlpi11DynamicConfigFromQuestion($question): array {
      $raw = $question->fields['extra_data'] ?? '{}';
      $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
      $config = self::normalizeDynamicFieldConfig(is_array($decoded) ? $decoded : []);
      $sourceId = (int)$config['source_question_id'];
      $itemtype = '';
      if ($sourceId > 0) {
         $source = new \Glpi\Form\Question();
         if ($source->getFromDB($sourceId)) {
            $sourceRaw = $source->fields['extra_data'] ?? '{}';
            $sourceExtra = is_string($sourceRaw) ? json_decode($sourceRaw, true) : $sourceRaw;
            if (is_array($sourceExtra) && !empty($sourceExtra['itemtype'])) {
               $itemtype = (string)$sourceExtra['itemtype'];
            }
         }
      }
      $config['itemtype'] = $itemtype;
      return $config;
   }

   public static function getConfiguredAttributeAllowlist(string $itemtype = ''): array {
      $key = strtolower(trim($itemtype));
      if (array_key_exists($key, self::$allowlistCache)) {
         return self::$allowlistCache[$key];
      }
      $allow = [];
      if (class_exists('Config')) {
         $values = Config::getConfigurationValues('plugin:Dynamicfields');
         $raw = $values['attribute_allowlist'] ?? '';
         if (is_string($raw) && trim($raw) !== '') {
            foreach (preg_split('/[\s,;]+/', strtolower($raw)) as $v) {
               $v = trim($v);
               if ($v !== '' && preg_match('/^[a-z0-9_\.]+$/', $v)) {
                  $allow[] = $v;
               }
            }
         }
      }
      if ($itemtype !== '') {
         $itemtypeLower = strtolower($itemtype);
         $allow = array_values(array_filter($allow, static function($v) use ($itemtypeLower) {
            if (strpos($v, '.') === false) {
               return true;
            }
            [$t, $f] = explode('.', $v, 2);
            return $t === $itemtypeLower && $f !== '';
         }));
         $allow = array_map(static function($v) {
            return strpos($v, '.') !== false ? explode('.', $v, 2)[1] : $v;
         }, $allow);
      }
      return self::$allowlistCache[$key] = array_values(array_unique($allow));
   }

   public static function getCurrentProfileId(): int {
      return (int)($_SESSION['glpiactiveprofile']['id'] ?? 0);
   }

   public static function resetAttributeCache(): void {
      self::$attributesCache = [];
      self::$baseAttributesCache = [];
      self::$allowlistCache = [];
      self::$policyCache = null;
   }

   public static function normalizeAttributePolicy($raw): array {
      if (is_string($raw)) {
         $decoded = json_decode($raw, true);
         $raw = is_array($decoded) ? $decoded : [];
      }
      if (!is_array($raw)) {
         return [];
      }
      $rules = [];
      foreach ($raw as $rule) {
         if (!is_array($rule)) {
            continue;
         }
         $itemtype = trim((string)($rule['itemtype'] ?? ''));
         if ($itemtype === '') {
            continue;
         }
         $profileId = max(0, (int)($rule['profile_id'] ?? 0));
         $allow = [];
         $deny = [];
         foreach ((is_array($rule['allow'] ?? null) ? $rule['allow'] : []) as $attr) {
            if (!is_scalar($attr)) {
               continue;
            }
            $attr = strtolower(trim((string)$attr));
            if ($attr !== '' && preg_match('/^[a-z0-9_]+$/', $attr)) {
               $allow[] = $attr;
            }
         }
         foreach ((is_array($rule['deny'] ?? null) ? $rule['deny'] : []) as $attr) {
            if (!is_scalar($attr)) {
               continue;
            }
            $attr = strtolower(trim((string)$attr));
            if ($attr !== '' && preg_match('/^[a-z0-9_]+$/', $attr)) {
               $deny[] = $attr;
            }
         }
         $allow = array_values(array_unique($allow));
         $deny = array_values(array_unique($deny));
         if (empty($allow) && empty($deny)) {
            continue;
         }
         $rules[] = [
            'itemtype'   => $itemtype,
            'profile_id' => $profileId,
            'allow'      => $allow,
            'deny'       => $deny,
         ];
      }
      return $rules;
   }

   public static function getAttributePolicyRules(): array {
      if (self::$policyCache !== null) {
         return self::$policyCache;
      }
      $raw = '';
      if (class_exists('Config')) {
         $values = Config::getConfigurationValues('plugin:Dynamicfields');
         $raw = $values['attribute_policy'] ?? '';
      }
      return self::$policyCache = self::normalizeAttributePolicy($raw);
   }

   public static function saveAttributePolicy(array $rules): void {
      $normalized = self::normalizeAttributePolicy($rules);
      if (class_exists('Config')) {
         Config::setConfigurationValues('plugin:Dynamicfields', [
            'attribute_policy' => json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
         ]);
      }
      self::resetAttributeCache();
   }

   private static function itemtypeMatchesPolicy(string $ruleItemtype, string $itemtype): bool {
      return strtolower(ltrim(trim($ruleItemtype), '\\')) === strtolower(ltrim(trim($itemtype), '\\'));
   }

   public static function isAttributeAllowedByPolicy(string $itemtype, string $attribute, ?int $profileId = null): bool {
      $attribute = strtolower(trim($attribute));
      if ($attribute === '' || !preg_match('/^[a-z0-9_]+$/', $attribute)) {
         return false;
      }
      // Sensitive/system columns are never released, even by an allow rule.
      if (in_array($attribute, self::SENSITIVE_COLUMNS, true) || in_array($attribute, self::SYSTEM_COLUMNS, true)) {
         return false;
      }
      // The base catalog includes internal columns so that a policy rule can
      // reference (allow/deny) them; being in the catalog is not permission.
      $baseAttributes = self::getBaseAttributesForItemtype($itemtype, true);
      if (!array_key_exists($attribute, $baseAttributes)) {
         return false;
      }
      // Note: the legacy allowlist is only a restrictive ceiling here; it
      // does not release internal columns (see INTERNAL_COLUMNS).
      $legacyAllowlist = self::getConfiguredAttributeAllowlist($itemtype);
      if (!empty($legacyAllowlist) && !in_array($attribute, $legacyAllowlist, true)) {
         return false;
      }

      $profileId = $profileId ?? self::getCurrentProfileId();
      $globalAllow = null;
      $globalDeny = [];
      $profileAllow = null;
      $profileDeny = [];
      foreach (self::getAttributePolicyRules() as $rule) {
         if (!self::itemtypeMatchesPolicy((string)$rule['itemtype'], $itemtype)) {
            continue;
         }
         $ruleProfileId = (int)$rule['profile_id'];
         if ($ruleProfileId === 0) {
            if (!empty($rule['allow'])) {
               $globalAllow = $globalAllow === null
                  ? $rule['allow']
                  : array_values(array_intersect($globalAllow, $rule['allow']));
            }
            if (!empty($rule['deny'])) {
               $globalDeny = array_values(array_unique(array_merge($globalDeny, $rule['deny'])));
            }
         } elseif ($profileId > 0 && $ruleProfileId === $profileId) {
            if (!empty($rule['allow'])) {
               $profileAllow = $profileAllow === null
                  ? $rule['allow']
                  : array_values(array_intersect($profileAllow, $rule['allow']));
            }
            if (!empty($rule['deny'])) {
               $profileDeny = array_values(array_unique(array_merge($profileDeny, $rule['deny'])));
            }
         }
      }
      if (in_array($attribute, $globalDeny, true) || in_array($attribute, $profileDeny, true)) {
         return false;
      }
      if ($globalAllow !== null && !in_array($attribute, $globalAllow, true)) {
         return false;
      }
      if ($profileAllow !== null && !in_array($attribute, $profileAllow, true)) {
         return false;
      }
      if (self::isInternalAttribute($attribute)) {
         // Blocked by default: only an explicit allow rule (global or for
         // the active profile) releases an internal column. The restrictive
         // checks above already applied, so a global allow cannot release
         // it for a profile whose own allow rule omits it, and vice versa.
         return ($globalAllow !== null && in_array($attribute, $globalAllow, true))
            || ($profileAllow !== null && in_array($attribute, $profileAllow, true));
      }
      return true;
   }

   public static function enforceAjaxRateLimit(int $limit = 300, int $window = 60): void {
      $now = time();
      $state = $_SESSION['dynamicfields_ajax_rate'] ?? null;
      if (
         !is_array($state)
         || (int)($state['window_start'] ?? 0) <= 0
         || ($now - (int)$state['window_start']) >= $window
      ) {
         $state = ['window_start' => $now, 'count' => 0];
      }
      $state['count'] = (int)($state['count'] ?? 0) + 1;
      $_SESSION['dynamicfields_ajax_rate'] = $state;

      if ($state['count'] > $limit) {
         $retry = max(1, $window - ($now - (int)$state['window_start']));
         http_response_code(429);
         header('Content-Type: application/json; charset=UTF-8');
         header('Retry-After: ' . $retry);
         echo json_encode(['error' => 'rate_limited']);
         exit;
      }
   }

   public static function isAllowedDynamicAttribute(string $itemtype, string $attribute): bool {
      $attribute = strtolower(trim($attribute));
      if ($attribute === '' || !preg_match('/^[a-z0-9_]+$/', $attribute)) {
         return false;
      }
      if (in_array($attribute, self::SENSITIVE_COLUMNS, true) || in_array($attribute, self::SYSTEM_COLUMNS, true)) {
         return false;
      }
      // Internal columns are not hard-blocked here: they are allowed only
      // when the attribute policy explicitly releases them.
      if (self::isInternalAttribute($attribute)
          && !self::isAttributeAllowedByPolicy($itemtype, $attribute)) {
         return false;
      }
      $attrs = self::getAttributesForItemtype($itemtype);
      return array_key_exists($attribute, $attrs);
   }

   public static function getGlpi11QuestionFormId($question): int {
      $sectionId = (int)($question->fields['forms_sections_id'] ?? 0);
      if ($sectionId <= 0) {
         return 0;
      }
      $section = new \Glpi\Form\Section();
      if (!$section->getFromDB($sectionId)) {
         return 0;
      }
      return (int)($section->fields['forms_forms_id'] ?? 0);
   }

   public static function getFormcreatorQuestionFormId(PluginFormcreatorQuestion $question): int {
      $section = new PluginFormcreatorSection();
      if (!$section->getFromDB((int)($question->fields['plugin_formcreator_sections_id'] ?? 0))) {
         return 0;
      }
      return (int)($section->fields['plugin_formcreator_forms_id'] ?? 0);
   }

   public static function isFormcreatorSourceQuestionCompatible(PluginFormcreatorQuestion $source, int $formId, int $currentQuestionId = 0): bool {
      if ($source->isNewItem() || $formId <= 0) {
         return false;
      }
      if (self::getFormcreatorQuestionFormId($source) !== $formId) {
         return false;
      }
      if (!in_array($source->fields['fieldtype'] ?? '', self::SOURCE_FIELDTYPES, true)) {
         return false;
      }
      $itemtype = self::getItemtypeForQuestion($source);
      if ($itemtype === '' || !class_exists($itemtype) || !is_subclass_of($itemtype, CommonDBTM::class)) {
         return false;
      }
      if ($currentQuestionId > 0) {
         $current = new PluginFormcreatorQuestion();
         if (!$current->getFromDB($currentQuestionId)) {
            return false;
         }
         if ((int)$source->getID() === $currentQuestionId) {
            return false;
         }
         if (self::getFormcreatorQuestionFormId($current) !== $formId) {
            return false;
         }
         $srcSec = new PluginFormcreatorSection();
         $curSec = new PluginFormcreatorSection();
         if ($srcSec->getFromDB((int)$source->fields['plugin_formcreator_sections_id']) && $curSec->getFromDB((int)$current->fields['plugin_formcreator_sections_id'])) {
            $srcPos = [(int)($srcSec->fields['order'] ?? 0), (int)($source->fields['row'] ?? 0), (int)($source->fields['col'] ?? 0), (int)$source->getID()];
            $curPos = [(int)($curSec->fields['order'] ?? 0), (int)($current->fields['row'] ?? 0), (int)($current->fields['col'] ?? 0), (int)$current->getID()];
            if ($srcPos >= $curPos) {
               return false;
            }
         }
      }
      return true;
   }

   public static function canViewFormcreatorFormByQuestion(PluginFormcreatorQuestion $question): bool {
      $formId = self::getFormcreatorQuestionFormId($question);
      if ($formId <= 0) {
         return false;
      }
      $form = new PluginFormcreatorForm();
      if (!$form->getFromDB($formId)) {
         return false;
      }
      if (method_exists($form, 'canViewForRequest')) {
         return $form->canViewForRequest();
      }
      return $form->canViewItem();
   }

   public static function canUpdateFormcreatorFormByQuestion(PluginFormcreatorQuestion $question): bool {
      if (!self::canViewFormcreatorFormByQuestion($question)) {
         return false;
      }
      if (method_exists('PluginFormcreatorForm', 'canCreate')) {
         return PluginFormcreatorForm::canCreate();
      }
      $formId = self::getFormcreatorQuestionFormId($question);
      $form = new PluginFormcreatorForm();
      return $formId > 0 && $form->getFromDB($formId) && method_exists($form, 'can') && $form->can($formId, UPDATE);
   }

   public static function isGlpi11SourceQuestionCompatible($source, int $formId, int $currentQuestionId = 0): bool {
      if ($source->isNewItem() || $formId <= 0) {
         return false;
      }
      $sourceFormId = self::getGlpi11QuestionFormId($source);
      if ($sourceFormId !== $formId) {
         return false;
      }
      $type = (string)($source->fields['type'] ?? '');
      if ($type === '' || (!is_a($type, \Glpi\Form\QuestionType\QuestionTypeItem::class, true) && !is_a($type, \Glpi\Form\QuestionType\QuestionTypeItemDropdown::class, true))) {
         return false;
      }
      $raw = $source->fields['extra_data'] ?? '{}';
      $extra = is_string($raw) ? json_decode($raw, true) : $raw;
      $itemtype = is_array($extra) ? (string)($extra['itemtype'] ?? '') : '';
      if ($itemtype === '' || !class_exists($itemtype) || !is_subclass_of($itemtype, CommonDBTM::class)) {
         return false;
      }
      if ($currentQuestionId > 0) {
         $current = new \Glpi\Form\Question();
         if ($current->getFromDB($currentQuestionId)) {
            $currentSection = (int)($current->fields['forms_sections_id'] ?? 0);
            $sourceSection = (int)($source->fields['forms_sections_id'] ?? 0);
            $currentRank = (int)($current->fields['vertical_rank'] ?? 0);
            $sourceRank = (int)($source->fields['vertical_rank'] ?? 0);
            $sourceId = (int)$source->getID();
            if ($sourceId === $currentQuestionId) {
               return false;
            }
            // same section: source must come before current; different sections: accept any previous section by order
            if ($currentSection === $sourceSection && $sourceRank >= $currentRank) {
               return false;
            }
            if ($currentSection !== $sourceSection) {
               $sec = new \Glpi\Form\Section();
               if ($sec->getFromDB($currentSection) && $sec2 = new \Glpi\Form\Section()) {
                  if ($sec2->getFromDB($sourceSection)) {
                     $curOrder = (int)($sec->fields['rank'] ?? 0);
                     $srcOrder = (int)($sec2->fields['rank'] ?? 0);
                     if ($srcOrder > $curOrder) {
                        return false;
                     }
                     if ($srcOrder === $curOrder && $sourceSection !== $currentSection) {
                        // ambiguous; reject
                        return false;
                     }
                  }
               }
            }
         }
      }
      return true;
   }

   public static function canViewGlpi11FormByQuestion($question): bool {
      $formId = self::getGlpi11QuestionFormId($question);
      if ($formId <= 0) {
         return false;
      }
      $form = new \Glpi\Form\Form();
      if (!$form->getFromDB($formId)) {
         return false;
      }
      return $form->canViewItem();
   }

   public static function canUpdateGlpi11FormByQuestion($question): bool {
      $formId = self::getGlpi11QuestionFormId($question);
      if ($formId <= 0) {
         return false;
      }
      $form = new \Glpi\Form\Form();
      if (!$form->getFromDB($formId)) {
         return false;
      }
      return $form->can($formId, UPDATE);
   }

   public static function canAnswerGlpi11FormByQuestion($question): bool {
      $formId = self::getGlpi11QuestionFormId($question);
      if ($formId <= 0) {
         return false;
      }
      $form = new \Glpi\Form\Form();
      if (!$form->getFromDB($formId)) {
         return false;
      }
      $params = new \Glpi\Form\AccessControl\FormAccessParameters(
         session_info: method_exists('Session', 'getCurrentSessionInfo') ? \Session::getCurrentSessionInfo() : null,
         url_parameters: $_GET
      );
      return \Glpi\Form\AccessControl\FormAccessControlManager::getInstance()->canAnswerForm($form, $params);
   }

   public static function resolveGlpi11ValueFromAnswers($question, array $answers = []): array {
      $config = self::getGlpi11DynamicConfigFromQuestion($question);
      $sourceId = (int)$config['source_question_id'];
      $attributes = $config['attributes'];
      $empty = ['value' => '', 'display' => ''];
      if ($sourceId <= 0 || empty($attributes)) {
         return $empty;
      }
      $source = new \Glpi\Form\Question();
      if (!$source->getFromDB($sourceId)) {
         return $empty;
      }
      $formId = self::getGlpi11QuestionFormId($question);
      if (!self::isGlpi11SourceQuestionCompatible($source, $formId, (int)$question->getID())) {
         return $empty;
      }
      $sourceRaw = $source->fields['extra_data'] ?? '{}';
      $sourceExtra = is_string($sourceRaw) ? json_decode($sourceRaw, true) : $sourceRaw;
      $itemtype = is_array($sourceExtra) ? (string)($sourceExtra['itemtype'] ?? '') : '';
      if (!self::areAllowedDynamicAttributes($itemtype, $attributes)) {
         return $empty;
      }
      $itemsId = self::extractItemsIdFromAnswer(self::extractSourceAnswer($answers, $sourceId));
      return self::resolveConfiguredValue($itemtype, $itemsId, $config);
   }

   /**
    * Extract the source question answer from a request/answers payload.
    *
    * GLPI 11 native forms name end-user inputs `answers_<question_id>`
    * (optionally `answers_<question_id>[items_id]`), so the submitted
    * payload carries flat `answers_<id>` keys — not an `answers` array.
    * Accept both shapes (and a nested `answers` array) for robustness.
    */
   public static function extractSourceAnswer(array $payload, int $sourceQuestionId): mixed {
      $flatKey = 'answers_' . $sourceQuestionId;
      if (array_key_exists($flatKey, $payload)) {
         return $payload[$flatKey];
      }
      $answers = $payload['answers'] ?? null;
      if (is_array($answers)) {
         if (array_key_exists($flatKey, $answers)) {
            return $answers[$flatKey];
         }
         if (array_key_exists($sourceQuestionId, $answers)) {
            return $answers[$sourceQuestionId];
         }
         if (array_key_exists((string)$sourceQuestionId, $answers)) {
            return $answers[(string)$sourceQuestionId];
         }
      }
      if (array_key_exists($sourceQuestionId, $payload)) {
         return $payload[$sourceQuestionId];
      }
      if (array_key_exists((string)$sourceQuestionId, $payload)) {
         return $payload[(string)$sourceQuestionId];
      }
      return null;
   }

   public static function extractItemsIdFromAnswer(mixed $answer): int {
      if (is_array($answer)) {
         if (isset($answer['item_id'])) {
            return (int)$answer['item_id'];
         }
         if (isset($answer['items_id'])) {
            return (int)$answer['items_id'];
         }
         if (isset($answer['id'])) {
            return (int)$answer['id'];
         }
         if (isset($answer['value'])) {
            return self::extractItemsIdFromAnswer($answer['value']);
         }
         // Prepared item answers can arrive as a list, e.g.
         // [['itemtype' => 'Computer', 'items_id' => 42]].
         foreach ($answer as $entry) {
            $itemsId = self::extractItemsIdFromAnswer($entry);
            if ($itemsId > 0) {
               return $itemsId;
            }
         }
         return 0;
      }
      if (is_numeric($answer)) {
         return (int)$answer;
      }
      return 0;
   }

   private static function singularizeAttributeToken(string $token): string {
      if (strlen($token) > 3 && substr($token, -3) === 'ies') {
         return substr($token, 0, -3) . 'y';
      }
      if (preg_match('/(s|x|z|ch|sh)es$/', $token)) {
         return substr($token, 0, -2);
      }
      if (strlen($token) > 1 && substr($token, -1) === 's' && substr($token, -2) !== 'ss') {
         return substr($token, 0, -1);
      }
      return $token;
   }

   /**
    * Human-readable label for a raw column name, e.g. users_id => "User",
    * locations_id => "Location", date_mod => "Date Modified",
    * ticket_tco => "Ticket TCO". Used when no search-option label exists
    * (raw-column fallback) or the label is the raw column name (issue #16).
    */
   public static function humanizeAttributeName(string $attribute): string {
      $attribute = strtolower(trim($attribute));
      if ($attribute === '') {
         return '';
      }
      $special = [
         'completename' => 'Complete name',
         'otherserial'  => 'Other serial',
         'uuid'         => 'UUID',
         'ticket_tco'   => 'Ticket TCO',
      ];
      if (isset($special[$attribute])) {
         return $special[$attribute];
      }

      $tokens = array_values(array_filter(
         explode('_', $attribute),
         static function ($token) {
            return $token !== '';
         }
      ));
      if (empty($tokens)) {
         return $attribute;
      }
      if (count($tokens) > 1 && in_array(end($tokens), ['id', 'ids'], true)) {
         // users_id / locations_ids: drop the suffix, singularize the noun.
         array_pop($tokens);
         $last = count($tokens) - 1;
         $tokens[$last] = self::singularizeAttributeToken($tokens[$last]);
      } else {
         // users_id_tech: drop the inner id, singularize the preceding noun.
         $idIndex = array_search('id', $tokens, true);
         if ($idIndex !== false && $idIndex > 0 && $idIndex < count($tokens) - 1) {
            $tokens[$idIndex - 1] = self::singularizeAttributeToken($tokens[$idIndex - 1]);
            array_splice($tokens, $idIndex, 1);
         }
      }

      $tokenLabels = [
         'uuid'        => 'UUID',
         'tco'         => 'TCO',
         'ip'          => 'IP',
         'mac'         => 'MAC',
         'os'          => 'OS',
         'url'         => 'URL',
         'id'          => 'ID',
         'num'         => 'Number',
         'mod'         => 'Modified',
         'lastupdater' => 'Last updater',
         'firstname'   => 'First name',
         'realname'    => 'Real name',
      ];
      $words = [];
      foreach ($tokens as $token) {
         $words[] = $tokenLabels[$token] ?? ucfirst($token);
      }
      return implode(' ', $words);
   }

   /**
    * Editor label for an attribute: friendly label with the raw column as
    * secondary reference, e.g. "Serial number (serial)" or, without a
    * search-option label, "User (users_id)". Never duplicates the column
    * reference when the label already carries it.
    */
   public static function formatAttributeLabel(string $attribute, ?string $label = null): string {
      $attribute = strtolower(trim($attribute));
      $label = trim((string)$label);
      if ($attribute === '') {
         return $label;
      }
      if ($label === '' || strcasecmp($label, $attribute) === 0) {
         $label = self::humanizeAttributeName($attribute);
      }
      if (strpos($label, '(' . $attribute . ')') !== false) {
         return $label;
      }
      return $label . ' (' . $attribute . ')';
   }

   /**
    * Plain friendly label of an attribute (search-option label when known,
    * otherwise the humanized column name), without the "(column)" suffix.
    * Used for the accessible name of an untitled dynamic question (#17).
    */
   public static function getAttributeDisplayLabel(string $itemtype, string $attribute): string {
      $attribute = strtolower(trim($attribute));
      if ($attribute === '') {
         return '';
      }
      if (trim($itemtype) !== '') {
         $baseAttributes = self::getBaseAttributesForItemtype($itemtype, true);
         if (isset($baseAttributes[$attribute])) {
            $label = (string)$baseAttributes[$attribute];
            $suffix = ' (' . $attribute . ')';
            if (substr($label, -strlen($suffix)) === $suffix) {
               $label = trim(substr($label, 0, -strlen($suffix)));
            }
            if ($label !== '') {
               return $label;
            }
         }
      }
      return self::humanizeAttributeName($attribute);
   }

   /**
    * Accessible name for a dynamic question (issue #17): the question title
    * when set, otherwise the friendly label(s) of the configured
    * attribute(s), otherwise the fallback (question type name).
    *
    * @param array<int,string> $attributeLabels
    */
   public static function buildAccessibleQuestionName(
      string $questionName,
      array $attributeLabels,
      string $fallback = 'Dynamic field'
   ): string {
      $questionName = trim($questionName);
      if ($questionName !== '') {
         return $questionName;
      }
      $labels = [];
      foreach ($attributeLabels as $label) {
         $label = trim((string)$label);
         if ($label !== '' && !in_array($label, $labels, true)) {
            $labels[] = $label;
         }
      }
      if (!empty($labels)) {
         return implode(', ', $labels);
      }
      $fallback = trim($fallback);
      return $fallback !== '' ? $fallback : 'Dynamic field';
   }

   /**
    * Base catalog of attributes of an itemtype: attribute => editor label
    * ("Friendly label (column)").
    *
    * Sensitive/system columns are always excluded. Internal columns
    * (INTERNAL_COLUMNS) are excluded by default; pass $includeInternal only
    * for the policy catalog (validating/referencing allow/deny rules) and
    * label lookup. The displayable list for editors/runtime is
    * getAttributesForItemtype(), which applies the attribute policy.
    */
   public static function getBaseAttributesForItemtype(string $itemtype, bool $includeInternal = false): array {
      global $DB;

      $key = strtolower(ltrim(trim($itemtype), '\\')) . ':' . ($includeInternal ? '1' : '0');
      if (array_key_exists($key, self::$baseAttributesCache)) {
         return self::$baseAttributesCache[$key];
      }
      if ($itemtype === '' || !class_exists($itemtype)) {
         return self::$baseAttributesCache[$key] = [];
      }
      if (!is_subclass_of($itemtype, CommonDBTM::class)) {
         return self::$baseAttributesCache[$key] = [];
      }

      $table      = $itemtype::getTable();
      $attributes = [];
      $hasSearchOption = false;

      $instance = new $itemtype();
      if (method_exists($instance, 'getSearchOptions')) {
         foreach ($instance->getSearchOptions() as $option) {
            if (!is_array($option)) {
               continue;
            }
            $field = $option['field'] ?? null;
            if ($field === null || $field === '') {
               continue;
            }
            // Only raw columns of the itemtype main table can be read back
            // directly from the item record (joined tables need a search).
            if (($option['table'] ?? $table) !== $table) {
               continue;
            }
            $hasSearchOption = true;
            if (isset($option['nosearch']) && $option['nosearch']) {
               continue;
            }
            if (isset($option['nodisplay']) && $option['nodisplay']) {
               continue;
            }
            $datatype = strtolower((string)($option['datatype'] ?? ''));
            if (in_array($datatype, ['password', 'passwd', 'file', 'files', 'image', 'picture'], true)) {
               continue;
            }
            $field = strtolower($field);
            if (in_array($field, self::SENSITIVE_COLUMNS) || in_array($field, self::SYSTEM_COLUMNS)) {
               continue;
            }
            if (!$includeInternal && self::isInternalAttribute($field)) {
               continue;
            }
            $attributes[$field] = self::formatAttributeLabel(
               $field,
               isset($option['name']) ? (string)$option['name'] : null
            );
         }
      }

      if (!$hasSearchOption && is_object($DB) && $DB->tableExists($table)) {
         // Fallback: raw columns of the main table, with humanized labels.
         // Only when the itemtype exposes no main-table search option at
         // all; filtered search options must not resurrect raw columns.
         foreach ($DB->listFields($table) as $col => $spec) {
            $col = strtolower($col);
            if (in_array($col, self::SENSITIVE_COLUMNS) || in_array($col, self::SYSTEM_COLUMNS)) {
               continue;
            }
            if (!$includeInternal && self::isInternalAttribute($col)) {
               continue;
            }
            $attributes[$col] = self::formatAttributeLabel($col);
         }
      }

      ksort($attributes);
      return self::$baseAttributesCache[$key] = $attributes;
   }

   public static function getAttributesForItemtype(string $itemtype): array {
      $profileId = self::getCurrentProfileId();
      $key = strtolower(ltrim(trim($itemtype), '\\')) . ':' . $profileId;
      if (array_key_exists($key, self::$attributesCache)) {
         return self::$attributesCache[$key];
      }
      // Start from the catalog including internal columns; the policy
      // filter below keeps an internal column only when an allow rule
      // explicitly releases it for this profile.
      $baseAttributes = self::getBaseAttributesForItemtype($itemtype, true);
      $attributes = [];
      foreach ($baseAttributes as $attribute => $label) {
         if (self::isAttributeAllowedByPolicy($itemtype, $attribute, $profileId)) {
            $attributes[$attribute] = $label;
         }
      }
      return self::$attributesCache[$key] = $attributes;
   }

   /**
    * Resolve the value of an attribute for a given item.
    *
    * @param string $itemtype
    * @param mixed  $itemsId   id of the item selected in the source question
    * @param string $attribute attribute name (column of the itemtype table)
    * @return array \{'value' => string, 'display' => string\}
    */
   public static function resolveAttributeValue(string $itemtype, $itemsId, string $attribute): array {
      $empty = ['value' => '', 'display' => ''];

      if ($itemtype === '' || !class_exists($itemtype)) {
         return $empty;
      }
      if (!is_subclass_of($itemtype, CommonDBTM::class)) {
         return $empty;
      }
      if ($itemsId === '' || $itemsId === null || $itemsId == '0') {
         return $empty;
      }

      $item    = new $itemtype();
      $itemsId = (int)$itemsId;
      if (!$item->getFromDB($itemsId)) {
         return $empty;
      }

      // Authorization: never resolve attributes of an item the current user
      // cannot view. items_id is fully attacker-controlled in front/ajax.php
      // (action=get_field_value), so without this check any authenticated user
      // could read attributes of arbitrary GLPI objects (IDOR).
      if (method_exists($item, 'can') && !$item->can($itemsId, READ)) {
         return $empty;
      }
      if (method_exists($item, 'canViewItem') && !$item->canViewItem()) {
         return $empty;
      }

      $attribute = strtolower(trim($attribute));
      if ($attribute === '' || !preg_match('/^[a-z0-9_]+$/', $attribute)) {
         return $empty;
      }

      // Defense-in-depth: never disclose sensitive or system columns, and
      // disclose internal columns only when the policy explicitly allows
      // them for the current profile.
      if (in_array($attribute, self::SENSITIVE_COLUMNS) || in_array($attribute, self::SYSTEM_COLUMNS)) {
         return $empty;
      }
      if (self::isInternalAttribute($attribute)
          && !self::isAttributeAllowedByPolicy($itemtype, $attribute)) {
         return $empty;
      }

      $attributes = self::getAttributesForItemtype($itemtype);
      if (!array_key_exists($attribute, $attributes)) {
         return $empty;
      }

      // CommonTreeDropdown display the full name in a single column
      if ($item instanceof CommonTreeDropdown
          && in_array($attribute, ['name', 'completename'], true)
          && isset($item->fields['completename'])
      ) {
         $value = (string)$item->fields['completename'];
         return ['value' => $value, 'display' => $value];
      }

      if (isset($item->fields[$attribute])) {
         $value = $item->fields[$attribute];
         $fk = self::resolveForeignKeyDisplayValue($attribute, $value);
         if ($fk !== null) {
            return $fk;
         }
         if (is_array($value)) {
            $value = json_encode($value);
         }
         $value = (string)$value;
         return ['value' => $value, 'display' => $value];
      }

      // Attribute is not a raw column (e.g. a computed search option):
      // resolve it through the GLPI search engine.
      return self::resolveViaSearchOption($item, $attribute);
   }

   /**
    * Resolve FK id columns to the related record name.
    *
    * @return array{value:string,display:string}|null
    */
   private static function resolveForeignKeyDisplayValue(string $field, mixed $value): ?array {
      if ($value === null || $value === '' || (is_numeric($value) && (int)$value <= 0)) {
         // Keep empty/zero as empty for FK fields.
         if (substr($field, -3) === '_id' || strpos($field, '_id_') !== false) {
            return ['value' => '', 'display' => ''];
         }
         return null;
      }
      if (!is_numeric($value)) {
         return null;
      }
      $id = (int)$value;
      if ($id <= 0) {
         return null;
      }

      $itemtype = '';
      if (function_exists('getItemtypeForForeignKeyField')) {
         $itemtype = (string)getItemtypeForForeignKeyField($field);
      } else {
         try {
            $dbu = new DbUtils();
            if (method_exists($dbu, 'getItemtypeForForeignKeyField')) {
               $itemtype = (string)$dbu->getItemtypeForForeignKeyField($field);
            }
         } catch (\Throwable $e) {
            $itemtype = '';
         }
      }

      if ($itemtype === '' || !class_exists($itemtype) || !is_subclass_of($itemtype, CommonDBTM::class)) {
         return null;
      }

      $linked = new $itemtype();
      if (!$linked->getFromDB($id)) {
         return null;
      }
      if (method_exists($linked, 'canViewItem') && !$linked->canViewItem()) {
         return ['value' => '', 'display' => ''];
      }

      $name = '';
      if ($linked instanceof CommonTreeDropdown && isset($linked->fields['completename']) && $linked->fields['completename'] !== '') {
         $name = (string)$linked->fields['completename'];
      } else if (method_exists($linked, 'getFriendlyName')) {
         $name = (string)$linked->getFriendlyName();
      } else if (method_exists($linked, 'getName')) {
         $name = (string)$linked->getName();
      } else {
         $name = (string)($linked->fields['name'] ?? $linked->fields['completename'] ?? '');
      }

      $name = trim($name);
      if ($name === '') {
         $name = (string)$id;
      }
      return ['value' => $name, 'display' => $name];
   }

   /**
    * Resolve an attribute value through the GLPI search engine.
    * This is used for values that are not raw columns of the itemtype table
    * (e.g. the email of a user, which lives in another table).
    *
    * @param CommonDBTM $item
    * @param string     $attribute
    * @return array \{'value' => string, 'display' => string\}
    */
   private static function resolveViaSearchOption(CommonDBTM $item, string $attribute): array {
      $empty = ['value' => '', 'display' => ''];

      $searchOption = null;
      if (method_exists($item, 'getSearchOptionByField')) {
         $searchOption = $item->getSearchOptionByField('name', $attribute);
      }
      if ($searchOption === null || !is_array($searchOption) || !isset($searchOption['id'])) {
         return $empty;
      }

      $data = Search::prepareDatasForSearch(get_class($item), [
         'criteria' => [
            [
               'field'      => $searchOption['id'],
               'searchtype' => 'contains',
               'value'      => '',
            ],
            [
               'field'      => 2, // id
               'searchtype' => 'equals',
               'value'      => $item->getID(),
            ],
         ],
      ]);
      Search::constructSQL($data);
      Search::constructData($data);

      $values = [];
      if (isset($data['data']['rows'])) {
         foreach ($data['data']['rows'] as $row) {
            $targetKey = get_class($item) . '_' . $searchOption['id'];
            if (isset($row[$targetKey]) && is_array($row[$targetKey])) {
               for ($i = 0; $i < $row[$targetKey]['count']; $i++) {
                  $values[] = (string)$row[$targetKey][$i]['name'];
               }
            }
         }
      }
      $value = implode(', ', $values);
      return ['value' => $value, 'display' => $value];
   }

   /**
    * Absolute URL of the plugin AJAX endpoint.
    *
    * @return string
    */
   public static function getAjaxUrl(): string {
      global $CFG_GLPI;

      return ($CFG_GLPI['root_doc'] ?? '') . '/plugins/dynamicfields/front/ajax.php';
   }

   /**
    * Current CSRF token for AJAX requests (sent via header, not URL).
    *
    * @return string
    */
   public static function getCsrfToken(): string {
      if (method_exists('Session', 'getNewCSRFToken')) {
         try {
            $token = Session::getNewCSRFToken(false);
            if (is_string($token) && $token !== '') {
               return $token;
            }
         } catch (\Throwable $e) {
            // fall through
         }
      }
      if (isset($_SESSION['_glpi_csrf_token']) && !empty($_SESSION['_glpi_csrf_token'])) {
         return (string)$_SESSION['_glpi_csrf_token'];
      }
      if (isset($_SESSION['glpicsrftokens']) && is_array($_SESSION['glpicsrftokens']) && !empty($_SESSION['glpicsrftokens'])) {
         return (string)array_key_last($_SESSION['glpicsrftokens']);
      }
      return '';
   }
}