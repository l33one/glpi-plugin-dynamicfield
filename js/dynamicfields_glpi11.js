(function () {
  'use strict';

  function getCsrfToken(root) {
    if (root && root.dataset && root.dataset.csrfToken) return root.dataset.csrfToken;
    var meta = document.querySelector('meta[property="glpi:csrf_token"], meta[name="glpi:csrf_token"]');
    if (meta && meta.content) return meta.content;
    var input = document.querySelector('input[name="_glpi_csrf_token"]');
    if (input && input.value) return input.value;
    return '';
  }

  function fetchJson(url, root) {
    var headers = {};
    var token = getCsrfToken(root);
    if (token) {
      headers['X-Glpi-Csrf-Token'] = token;
    }
    return fetch(url, {credentials: 'same-origin', headers: headers}).then(function (res) {
      if (!res.ok) {
        throw new Error('HTTP ' + res.status);
      }
      return res.json();
    });
  }

  function getSourceValue(sourceQuestionId) {
    // GLPI 11 native forms: inputs named answers_<id> or answers_<id>[items_id]
    var direct = document.querySelector('[name="answers_' + sourceQuestionId + '"]');
    if (direct && direct.value) return direct.value;
    var item = document.querySelector('[name="answers_' + sourceQuestionId + '[items_id]"]');
    if (item && item.value) return item.value;
    // dropdown hidden input pattern
    var hidden = document.querySelector('input[type="hidden"][name$="answers_' + sourceQuestionId + ']"]');
    if (hidden && hidden.value) return hidden.value;
    // select2 may keep value on select
    var sel = document.querySelector('select[name="answers_' + sourceQuestionId + '"], select[name="answers_' + sourceQuestionId + '[items_id]"]');
    if (sel && sel.value) return sel.value;
    return '';
  }

  var initializedAdminFields = new WeakSet();

  function getCurrentFormId() {
    var input = document.querySelector('#main-form input[name="id"]');
    if (input && input.value) return input.value;
    return new URLSearchParams(window.location.search).get('id') || '';
  }

  function getStr(root, key, fallback) {
    var datasetKey = {
      selectQuestion: 'strSelectQuestion',
      selectAttributes: 'strSelectAttributes',
      loading: 'strLoading',
      error: 'strError',
      sourceChanged: 'strSourceChanged',
      noOptions: 'strNoOptions',
      attributesLoaded: 'strAttributesLoaded'
    }[key];
    var value = datasetKey && root && root.dataset ? root.dataset[datasetKey] : '';
    return value || fallback;
  }

  function setFeedback(root, text, isError) {
    var feedback = root ? root.querySelector('[data-df-admin-feedback]') : null;
    if (!feedback) return;
    feedback.textContent = text || '';
    feedback.classList.toggle('text-danger', !!isError);
    feedback.classList.toggle('text-muted', !isError);
  }

  function appendOptions(parent, items) {
    (items || []).forEach(function (item) {
      var option = document.createElement('option');
      option.value = item.value;
      option.textContent = item.label;
      parent.appendChild(option);
    });
  }

  function fillOptions(select, placeholder, items, preserveSelection) {
    var isMultiple = !!select.multiple;
    var selectedValues = [];
    if (preserveSelection !== false) {
      selectedValues = isMultiple
        ? Array.prototype.map.call(select.selectedOptions, function (o) { return o.value; })
        : [select.value];
    }
    select.innerHTML = '';
    var first = null;
    if (!isMultiple) {
      first = document.createElement('option');
      first.value = '0';
      first.textContent = placeholder;
      select.appendChild(first);
    }

    var groups = [];
    var byGroup = Object.create(null);
    (items || []).forEach(function (item) {
      var group = item.group || '';
      if (!byGroup[group]) {
        byGroup[group] = {label: group, items: []};
        groups.push(byGroup[group]);
      }
      byGroup[group].items.push(item);
    });
    var useGroups = groups.length > 1 || (groups.length === 1 && groups[0].label !== '');
    if (useGroups) {
      groups.forEach(function (group) {
        var optgroup = document.createElement('optgroup');
        optgroup.label = group.label;
        appendOptions(optgroup, group.items);
        select.appendChild(optgroup);
      });
    } else {
      appendOptions(select, items || []);
    }

    if (isMultiple) {
      Array.prototype.forEach.call(select.options, function (o) {
        o.selected = selectedValues.indexOf(o.value) !== -1;
      });
    } else if (selectedValues[0] && Array.prototype.some.call(select.options, function (o) { return o.value === selectedValues[0]; })) {
      select.value = selectedValues[0];
    } else if (selectedValues[0] !== '') {
      select.value = first.value;
    }
  }

  function filterSourceOptions(source, query) {
    var needle = (query || '').trim().toLowerCase();
    var groups = source.querySelectorAll('optgroup');
    if (groups.length === 0) {
      Array.prototype.forEach.call(source.options, function (option) {
        if (option.value === '0') {
          option.hidden = false;
          return;
        }
        option.hidden = needle !== '' && option.textContent.toLowerCase().indexOf(needle) === -1;
      });
      return;
    }
    Array.prototype.forEach.call(groups, function (group) {
      var hasVisible = false;
      Array.prototype.forEach.call(group.querySelectorAll('option'), function (option) {
        var visible = needle === '' || option.textContent.toLowerCase().indexOf(needle) !== -1 || group.label.toLowerCase().indexOf(needle) !== -1;
        option.hidden = !visible;
        hasVisible = hasVisible || visible;
      });
      group.hidden = !hasVisible;
    });
  }

  async function refreshAdminSourceQuestions(root, source) {
    var ajaxUrl = root.dataset.ajaxUrl;
    var formId = getCurrentFormId();
    if (!ajaxUrl || !formId) return;
    var questionId = root.dataset.questionId || '0';
    var placeholder = getStr(root, 'selectQuestion', 'Select a question...');
    var search = root.querySelector('[data-df-source-search]');
    try {
      var url = ajaxUrl + '?action=get_source_questions_glpi11'
        + '&form_id=' + encodeURIComponent(formId)
        + '&question_id=' + encodeURIComponent(questionId);
      var data = await fetchJson(url, root);
      fillOptions(source, placeholder, data.questions || [], true);
      if (search && search.value) filterSourceOptions(source, search.value);
      if ((data.questions || []).length === 0) {
        setFeedback(root, getStr(root, 'noOptions', 'No compatible source question found before this field.'), true);
      }
    } catch (e) {
      setFeedback(root, getStr(root, 'error', 'Could not load options.'), true);
    }
  }

  async function refreshAdminAttributes(root, source, attr, sourceChanged) {
    var ajaxUrl = root.dataset.ajaxUrl;
    if (!ajaxUrl) return;
    var placeholder = getStr(root, 'selectAttributes', 'Select one or more attributes...');
    if (!source.value || source.value === '0') {
      fillOptions(attr, placeholder, [], false);
      setFeedback(root, sourceChanged ? getStr(root, 'sourceChanged', 'Source question changed. Review the selected attributes.') : '', false);
      return;
    }
    setFeedback(root, getStr(root, 'loading', 'Loading...'), false);
    fillOptions(attr, placeholder, [], false);
    attr.disabled = true;
    try {
      var questionId = root.dataset.questionId || '0';
      var url = ajaxUrl + '?action=get_attributes_glpi11&source_question_id=' + encodeURIComponent(source.value)
        + '&question_id=' + encodeURIComponent(questionId);
      var data = await fetchJson(url, root);
      attr.disabled = false;
      fillOptions(attr, placeholder, data.attributes || [], false);
      if ((data.attributes || []).length === 0) {
        setFeedback(root, getStr(root, 'noOptions', 'No compatible source question found before this field.'), true);
      } else {
        setFeedback(root, sourceChanged
          ? getStr(root, 'sourceChanged', 'Source question changed. Review the selected attributes.')
          : getStr(root, 'attributesLoaded', 'Attributes loaded.'), false);
      }
    } catch (e) {
      attr.disabled = false;
      fillOptions(attr, placeholder, [], false);
      setFeedback(root, getStr(root, 'error', 'Could not load options.'), true);
    }
  }

  function initAdminField(root) {
    if (initializedAdminFields.has(root)) return;
    initializedAdminFields.add(root);
    var source = root.querySelector('[data-df-source-select]');
    var attr = root.querySelector('[data-df-attribute-select]');
    var search = root.querySelector('[data-df-source-search]');
    if (!source || !attr) return;
    source.addEventListener('change', function () {
      refreshAdminAttributes(root, source, attr, true);
    });
    source.addEventListener('focus', function () {
      refreshAdminSourceQuestions(root, source);
    });
    if (search) {
      search.addEventListener('input', function () {
        filterSourceOptions(source, search.value);
      });
    }
    if (source.options.length <= 1) {
      refreshAdminSourceQuestions(root, source);
    }
  }

  function initAdminFields() {
    document.querySelectorAll('.plugin-dynamicfields-admin').forEach(initAdminField);
  }

  function getFieldAttributes(container) {
    try {
      var parsed = JSON.parse(container.dataset.attributes || '[]');
      if (Array.isArray(parsed) && parsed.length > 0) return parsed;
    } catch (e) {
    }
    return container.dataset.attribute ? [container.dataset.attribute] : [];
  }

  function bindField(container) {
    var input = container.querySelector('input[data-df-native]');
    if (!input || input.dataset.dfBound === '1') return;
    input.dataset.dfBound = '1';
    var sourceQuestionId = container.dataset.sourceQuestionId;
    var attributes = getFieldAttributes(container);
    var separator = container.dataset.separator || '';
    var fallback = container.dataset.fallback || '';
    var template = container.dataset.template || '';
    var ajaxUrl = container.dataset.ajaxUrl;
    if (!sourceQuestionId || attributes.length === 0 || !ajaxUrl) return;

    async function refresh() {
      var itemsId = getSourceValue(sourceQuestionId);
      if (!itemsId || itemsId === '0' || itemsId === '-1') {
        input.value = fallback;
        return;
      }
      try {
        var questionId = (input.name || '').match(/answers_(\d+)/);
        var qid = questionId ? questionId[1] : '';
        var url = ajaxUrl + '?action=get_field_value_glpi11'
          + '&source_question_id=' + encodeURIComponent(sourceQuestionId)
          + '&question_id=' + encodeURIComponent(qid)
          + '&items_id=' + encodeURIComponent(itemsId)
          + '&attributes=' + encodeURIComponent(attributes.join(','))
          + '&separator=' + encodeURIComponent(separator)
          + '&fallback=' + encodeURIComponent(fallback)
          + '&template=' + encodeURIComponent(template);
        var data = await fetchJson(url, container);
        input.value = (data && data.value) ? data.value : fallback;
      } catch (e) {
        input.value = fallback;
      }
    }

    document.addEventListener('change', function (ev) {
      var t = ev.target;
      if (!t || !t.name) return;
      if (t.name === 'answers_' + sourceQuestionId || t.name === 'answers_' + sourceQuestionId + '[items_id]') {
        refresh();
      }
    });

    // select2
    if (window.jQuery) {
      jQuery(document).on('change select2:select select2:clear', '[name="answers_' + sourceQuestionId + '"], [name="answers_' + sourceQuestionId + '[items_id]"]', refresh);
    }

    refresh();
  }

  function init() {
    document.querySelectorAll('.plugin-dynamicfields-glpi11').forEach(bindField);
    initAdminFields();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
  // also observe dynamic renders
  new MutationObserver(init).observe(document.documentElement, {childList: true, subtree: true});
})();
