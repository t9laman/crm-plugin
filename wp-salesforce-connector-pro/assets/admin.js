(function($) {
  'use strict';

  function getNonce() {
    return (window.wpsfAdmin && window.wpsfAdmin.nonce) ? window.wpsfAdmin.nonce : '';
  }

  function getAjaxUrl() {
    return (window.wpsfAdmin && window.wpsfAdmin.ajaxUrl) ? window.wpsfAdmin.ajaxUrl : window.ajaxurl;
  }

  function escapeHtml(value) {
    return String(value)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function toggleConnectionFields() {
    var method = $('#wpsf-connection-method').val() || 'oauth';
    $('.wpsf-field').closest('tr').hide();
    $('.wpsf-field.wpsf-method-' + method).closest('tr').show();
  }

  function addMappingRow(formKey, sfField) {
    var row = '<tr>' +
      '<td><input type="text" class="regular-text" name="wpsf_form_keys[]" value="' + escapeHtml(formKey || '') + '" pattern="[a-zA-Z0-9_\\-]+" required></td>' +
      '<td><input type="text" class="regular-text" name="wpsf_sf_fields[]" value="' + escapeHtml(sfField || '') + '" required></td>' +
      '</tr>';
    $('#wpsf-mapping-table tbody').append(row);
  }

  $('#wpsf-connection-method').on('change', toggleConnectionFields);
  toggleConnectionFields();

  $('#wpsf-load-objects').on('click', function() {
    var $select = $('#wpsf-object-select');
    $select.prop('disabled', true).html('<option>Loading...</option>');

    $.post(getAjaxUrl(), { action: 'wpsf_load_objects', nonce: getNonce() })
      .done(function(response) {
        if (!response.success) {
          alert(response.data && response.data.message ? response.data.message : 'Failed to load objects.');
          return;
        }

        var selected = $select.data('selected') || '';
        var options = '<option value="">Select object</option>';
        (response.data.objects || []).forEach(function(obj) {
          var sel = selected === obj.name ? ' selected' : '';
          options += '<option value="' + escapeHtml(obj.name) + '"' + sel + '>' + escapeHtml(obj.label + ' (' + obj.name + ')') + '</option>';
        });
        $select.html(options).prop('disabled', false);
        if (selected) {
          $('#wpsf_object_name').val(selected);
        }
      })
      .fail(function() {
        alert('Network error while loading objects.');
        $select.prop('disabled', false);
      });
  });

  $('#wpsf-object-select').on('change', function() {
    $('#wpsf_object_name').val($(this).val());
  });

  $('#wpsf-load-fields').on('click', function() {
    var objectName = $('#wpsf-object-select').val();
    if (!objectName) {
      alert('Please select an object first.');
      return;
    }

    $.post(getAjaxUrl(), { action: 'wpsf_load_fields', nonce: getNonce(), object: objectName })
      .done(function(response) {
        if (!response.success) {
          alert(response.data && response.data.message ? response.data.message : 'Failed to load fields.');
          return;
        }

        $('#wpsf-mapping-table tbody').empty();
        (response.data.fields || []).forEach(function(field) {
          addMappingRow('', field.name);
        });
      })
      .fail(function() {
        alert('Network error while loading fields.');
      });
  });

  $('#wpsf-add-map-row').on('click', function() {
    addMappingRow('', '');
  });

  $('#wpsf-test-connection').on('click', function() {
    var $result = $('#wpsf-test-result');
    $result.removeClass('error success').text('Testing...');

    $.post(getAjaxUrl(), { action: 'wpsf_test_connection', nonce: getNonce() })
      .done(function(response) {
        if (response.success) {
          $result.addClass('success').text(response.data.message || 'Connection successful.');
        } else {
          $result.addClass('error').text(response.data && response.data.message ? response.data.message : 'Connection failed.');
        }
      })
      .fail(function() {
        $result.addClass('error').text('Network error.');
      });
  });
})(jQuery);
