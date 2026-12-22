/**
 * -------------------------------------------------------------------------
 *  GLPI Plugin "Campos Dinâmicos Formulário" (dynamicfields)
 *  -------------------------------------------------------------------------
 *  Client side behaviour of the "Campo Dinâmico" question type.
 *
 *  1. Designer (form builder):
 *     pluginDynamicfields_onSourceQuestionChange() reloads the "Attribute"
 *     parameter dropdown through front/ajax.php?action=get_attributes when
 *     the designer changes the source question.
 *
 *  2. End user (form):
 *     pluginDynamicfieldsBindField() binds a "change" listener on the source
 *     question select. When the user picks an item, an AJAX request
 *     (action=get_field_value) resolves the configured attribute and the
 *     value is injected into the read-only input of the dynamic field.
 *  -------------------------------------------------------------------------
 *  LICENSE: GPL-2.0+
 *  -------------------------------------------------------------------------
 */

(function ($) {
   'use strict';

   function getCsrfToken($context) {
      var token = '';
      if ($context && $context.length) {
         token = $context.closest('[data-csrf-token]').data('csrf-token') || '';
      }
      if (!token) {
         token = $('meta[property="glpi:csrf_token"]').attr('content')
            || $('meta[name="glpi:csrf_token"]').attr('content')
            || $('input[name="_glpi_csrf_token"]').first().val()
            || '';
      }
      return token;
   }

   window.pluginDynamicfieldsSyncAttributeConfig = function (questionId) {
      var $container = $('#plugin_dynamicfields_attribute_parameter_' + questionId);
      if ($container.length === 0) {
         return;
      }
      var $hidden = $container.find('[data-df-attr-hidden]').first();
      var $select = $container.find('[data-df-attribute-select]').first();
      if (!$hidden.length || !$select.length) {
         return;
      }

      var attributes = $select.val();
      if (!Array.isArray(attributes)) {
         attributes = attributes ? [attributes] : [];
      }
      var separator = $container.find('[data-df-separator]').val();
      if (separator === undefined) {
         separator = $container.attr('data-default-separator') || ' - ';
      }
      var fallback = $container.find('[data-df-fallback]').val() || '';
      var template = $container.find('[data-df-template]').val() || '';

      var value = '';
      if (attributes.length === 1 && separator === ' - ' && fallback === '' && template === '') {
         value = attributes[0];
      } else {
         value = JSON.stringify({
            attributes: attributes,
            separator: separator,
            fallback: fallback,
            template: template
         });
      }
      $hidden.val(value);
   };

   if (window.jQuery) {
      jQuery(document).on(
         'change input',
         '[data-df-attr-config] [data-df-attribute-select], [data-df-attr-config] [data-df-separator], [data-df-attr-config] [data-df-fallback], [data-df-attr-config] [data-df-template]',
         function () {
            var $container = jQuery(this).closest('[data-df-attr-config]');
            window.pluginDynamicfieldsSyncAttributeConfig($container.attr('data-df-attr-config'));
         }
      );
   }

   /**
    * Designer: source question changed. Refresh the attribute dropdown.
    *
    * @param {HTMLElement} select the source question <select>
    */
   window.pluginDynamicfields_onSourceQuestionChange = function (select) {
      var $select = $(select);
      var $wrapper = $select.closest('[data-question-id]');
      if ($wrapper.length === 0) {
         return;
      }

      var questionId = $wrapper.data('question-id');
      var sourceQuestionId = $select.val();
      var ajaxUrl = $wrapper.data('ajax-url');
      var $container = $('#plugin_dynamicfields_attribute_parameter_' + questionId);
      if (!$container.length) {
         return;
      }

      // The designer form has a single "fieldtype" select. When editing an
      // existing question and changing its type to this one, the question in
      // the DB still holds the OLD type, so force the current fieldtype to
      // make sure the parameter is rendered as _parameters[dynamic][...].
      var $fieldtype = $select.closest('form').find('select[name="fieldtype"]');
      var fieldtype = $fieldtype.length ? $fieldtype.val() : 'dynamic';
      var loadingText = $wrapper.attr('data-str-loading') || 'Loading...';
      var errorText = $wrapper.attr('data-str-error') || 'Could not load options.';
      var sourceChangedText = $wrapper.attr('data-str-source-changed') || '';

      if (!sourceQuestionId) {
         // Keep the parameter present in the submitted form
         // (_parameters[fieldtype][param] is mandatory for Formcreator).
         $container.empty();
         $container.append($('<input>', {
            type: 'hidden',
            name: $container.data('param-name'),
            value: ''
         }));
         return;
      }

      $container.html($('<span>', {'class': 'text-muted small'}).text(loadingText));

      $.ajax({
         url: ajaxUrl,
         type: 'GET',
         data: {
            action: 'get_attributes',
            source_question_id: sourceQuestionId,
            question_id: questionId,
            fieldtype: fieldtype
         },
         dataType: 'html',
         beforeSend: function (xhr) {
            var token = getCsrfToken($wrapper);
            if (token) {
               xhr.setRequestHeader('X-Glpi-Csrf-Token', token);
            }
         },
         success: function (html) {
            $container.replaceWith(html);
            var $newContainer = $('#plugin_dynamicfields_attribute_parameter_' + questionId);
            if ($newContainer.length && sourceChangedText) {
               $newContainer.append($('<span>', {'class': 'text-muted small d-block'}).text(sourceChangedText));
            }
         },
         error: function () {
            // Keep the parameter present so the question can still be saved.
            $container.empty();
            $container.append($('<input>', {
               type: 'hidden',
               name: $container.data('param-name'),
               value: ''
            }));
            $container.append($('<span>', {'class': 'text-danger small d-block'}).text(errorText));
         }
      });
   };

   /**
    * Designer: initialise the "Attribute" parameter when a source question is
    * already selected on page load. This happens when the form has a single
    * compatible question (the <select> is pre-select its only option), so the
    * "change" event never fires and the attribute dropdown would stay empty.
    *
    * @param {number} questionId id of the dynamic field question
    */
   window.pluginDynamicfieldsInitSourceQuestion = function (questionId) {
      var $wrapper = $('#plugin_dynamicfields_source_question_' + questionId);
      var $select = $wrapper.length ? $wrapper.find('select').first() : $();

      // The "attribute" parameter is rendered after the "source question" one;
      // retry briefly in case the container is not in the DOM yet.
      var $container = $('#plugin_dynamicfields_attribute_parameter_' + questionId);
      if ($wrapper.length && $select.length && !$container.length) {
         window.setTimeout(function () {
            window.pluginDynamicfieldsInitSourceQuestion(questionId);
         }, 100);
         return;
      }

      if (!$wrapper.length || !$select.length || !$select.val() || !$container.length) {
         return;
      }

      // Skip when the attribute dropdown is already rendered (e.g. an edited
      // question whose parameters were persisted server-side).
      if ($container.find('select').length > 0) {
         return;
      }

      window.pluginDynamicfields_onSourceQuestionChange($select[0]);
   };

   /**
    * End user: bind a dynamic field input to its source question.
    *
    * @param {string} fieldName name of the dynamic field input
    * @param {string} rand      random suffix of the input DOM id
    */
   window.pluginDynamicfieldsBindField = function (fieldName, rand) {
      var $input = $('#' + fieldName + '_' + rand);
      if ($input.length === 0) {
         return;
      }

      var sourceQuestionId = $input.data('source-question');
      var attributes = [];
      try {
         attributes = JSON.parse($input.attr('data-attributes') || '[]');
      } catch (e) {
         attributes = [];
      }
      if (!Array.isArray(attributes) || attributes.length === 0) {
         var legacyAttribute = $input.data('attribute');
         attributes = legacyAttribute ? [legacyAttribute] : [];
      }
      var separator = $input.attr('data-separator');
      if (separator === undefined) {
         separator = ' - ';
      }
      separator = separator || '';
      var fallback = $input.attr('data-fallback') || '';
      var template = $input.attr('data-template') || '';
      var ajaxUrl = $input.data('ajax-url');
      if (!sourceQuestionId || attributes.length === 0 || !ajaxUrl) {
         return;
      }

      var sourceFieldName = 'formcreator_field_' + sourceQuestionId;
      var questionId = ($input.attr('name') || '').replace('formcreator_field_', '');

      var refresh = function () {
         var $source = $('select[name="' + sourceFieldName + '"]');
         var itemsId = $source.length ? $source.val() : null;
         if (!itemsId) {
            $input.val(fallback);
            return;
         }

         $.ajax({
            url: ajaxUrl,
            type: 'GET',
            data: {
               action: 'get_field_value',
               source_question_id: sourceQuestionId,
               question_id: questionId,
               items_id: itemsId,
               attributes: attributes.join(','),
               separator: separator,
               fallback: fallback,
               template: template
            },
            dataType: 'json',
            beforeSend: function (xhr) {
               var token = $input.data('csrf-token') || getCsrfToken($input);
               if (token) {
                  xhr.setRequestHeader('X-Glpi-Csrf-Token', token);
               }
            },
            success: function (response) {
               $input.val((response && response.value) ? response.value : fallback);
            },
            error: function () {
               $input.val(fallback);
            }
         });
      };

      // Refresh when the user changes the source question
      $(document).on('change', 'select[name="' + sourceFieldName + '"]', refresh);

      // Refresh when the form (re)evaluates question visibility
      $(document).on('plugin_formcreator.reform plugin_dynamicfields.refresh', refresh);

      // Initial value (e.g. when a default answer is pre-filled)
      refresh();
   };
})(window.jQuery || {});