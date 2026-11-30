jQuery(document).ready(function($) {
  const gatewayId = gatewaySettings.gatewayId;
  const apiUrl = gatewaySettings.apiUrl;
  const nonce = gatewaySettings.nonce;

  const SECRET_MASK = '******';
  const INVALID_URL_ERROR_CODE = 4022;
  const $apiEnvField = $('#woocommerce_forumpay_api_url');
  const $apiUrlOverrideField = $('#woocommerce_forumpay_api_url_override');
  const $apiUserField = $('#woocommerce_forumpay_api_user');
  const $apiSecretField = $('#woocommerce_forumpay_api_key');

  function normalizeUrl(url) {
    url = (url || '').trim();
    if (!url) {
      return '';
    }

    return url.replace(/\/+$/, '').toLowerCase();
  }

  function escapeHtml(text) {
    return $('<div>').text(text).html();
  }

  const permissionNotices = {
    MISSING_PERMISSIONS: {
      noticeClass: 'notice-error',
      iconClass: 'dashicons-no-alt',
      iconColor: '#d63638',
      text: 'This API key cannot sell. Create an API key with <strong>Can perform Payments</strong> (<code>can_sell</code>) enabled, then use that key here. Checkout will not work until then.',
    },
    EXCESS_PERMISSIONS: {
      noticeClass: 'notice-warning',
      iconClass: 'dashicons-warning',
      iconColor: '#dba617',
      text: 'This API key has more permissions than WooCommerce needs. Create a new API key with only <strong>Can perform Payments</strong> (<code>can_sell</code>), then use that key here.',
    },
    UNKNOWN: {
      noticeClass: 'notice-info',
      iconClass: 'dashicons-info',
      iconColor: '#72aee6',
      text: 'API key permissions could not be verified.',
    },
  };

  function buildPermissionsNoticeHtml(permissionsStatus, permissions) {
    const notice = permissionNotices[permissionsStatus];
    if (!notice) {
      return '';
    }

    const list = Array.isArray(permissions) && permissions.length > 0
      ? permissions.map((permission) => `<code>${escapeHtml(permission)}</code>`).join(', ')
      : '<em>none</em>';
    const enabledHtml = Array.isArray(permissions) ? `<p><strong>Enabled permissions:</strong> ${list}</p>` : '';

    return `<div class="notice ${notice.noticeClass} inline" style="margin-top: 12px;">
      <p><span class="dashicons ${notice.iconClass}" style="color: ${notice.iconColor}; margin-right: 5px;"></span><strong>API Key Permissions</strong></p>
      <p>${notice.text}</p>
      ${enabledHtml}
    </div>`;
  }

  // Delivery status values come from the ForumPay webhook notification (last_status).
  function webhookFailureReason(status, responseCode) {
    switch (status) {
      case 'ok':
        // Delivered with a 2xx response, but the body was not this shop's webhook reply
        return 'Wrong response body';
      case 'wrong_response_code':
        return responseCode ? `Wrong response code (HTTP ${responseCode})` : 'Wrong response code';
      case 'timeout':
        return 'Timeout';
      case 'connection_error':
        return 'Connection error';
      case 'system_error':
        return 'System error';
      default:
        return 'Unknown error';
    }
  }

  function buildWebhookHtml(response) {
    const {webhookSuccess, webhookPingResponse} = response || {};
    if (!webhookSuccess || !webhookPingResponse) {
      return '';
    }

    if (webhookSuccess === 'OK') {
      return `<div class="notice notice-success inline" style="margin-top: 12px;">
      <p><span class="dashicons dashicons-yes-alt" style="color: #00a32a; margin-right: 5px;"></span><strong>Webhook Test Successful</strong></p>
      <p><strong>Webhook responded:</strong> OK</p>
    </div>`;
    }

    const {status, duration, webhookUrl, responseCode, responseBody} = webhookPingResponse;
    const details = [
      ['Reason', webhookFailureReason(status, responseCode)],
      ['Duration', duration === undefined || duration === null ? '' : `${duration} seconds`],
      ['Webhook URL', webhookUrl],
      ['Response Code', responseCode || ''],
      ['Response Body', responseBody || ''],
    ]
      .filter(([, value]) => value !== undefined && value !== null && value !== '')
      .map(([label, value]) => `
      <p><strong>${label}:</strong> ${escapeHtml(value)}</p>`)
      .join('');

    return `<div class="notice notice-error inline" style="margin-top: 12px;">
      <p><span class="dashicons dashicons-no-alt" style="color: #d63638; margin-right: 5px;"></span><strong>Webhook Test Failed</strong></p>
      <p><strong>Webhook responded:</strong> FAILED</p>${details}
    </div>`;
  }

  const savedApiEnv = normalizeUrl($apiEnvField.val());
  const savedOverride = normalizeUrl($apiUrlOverrideField.val());

  const $credentialNotice = $('<p id="forumpay-api-url-change-notice" class="description" style="display:none; color:#d63638;">Enter your API Secret to change the API environment.</p>');
  $apiSecretField.closest('td').append($credentialNotice);

  function apiEnvChanged(env) {
    return normalizeUrl(env) !== savedApiEnv;
  }

  function overrideChanged(override) {
    return normalizeUrl(override) !== savedOverride;
  }

  function secretFieldValue() {
    return ($apiSecretField.val() || '').trim();
  }

  function envOrOverrideChanged() {
    return apiEnvChanged($apiEnvField.val()) || overrideChanged($apiUrlOverrideField.val());
  }

  function needsRealSecretForEnvChange() {
    if (!envOrOverrideChanged()) {
      return false;
    }
    const secret = secretFieldValue();
    return secret === '' || secret === SECRET_MASK;
  }

  function getPingPayload(webhookUrl) {
    return {
      apiEnv: $apiEnvField.val(),
      apiKey: $apiUserField.val(),
      apiSecret: secretFieldValue(),
      apiUrlOverride: $apiUrlOverrideField.val(),
      webhookUrl: webhookUrl,
      forumpay_nonce: nonce,
    };
  }

  function updateTestButtonState() {
    const webhookUrlField = $(`#woocommerce_${gatewayId}_webhook_url`);
    const testWebhookButton = $('#woocommerce_forumpay_test_webhook');
    const apiTestButton = $('#woocommerce_forumpay_api_test');
    const autoconfigureButton = $('#woocommerce_forumpay_autoconfigure_webhook');
    const envChangeNeedsSecret = needsRealSecretForEnvChange();
    const webhookEmpty = webhookUrlField.val().trim() === '';

    testWebhookButton.prop('disabled', webhookEmpty || envChangeNeedsSecret);
    apiTestButton.prop('disabled', envChangeNeedsSecret);
    autoconfigureButton.prop('disabled', envChangeNeedsSecret);
    $credentialNotice.toggle(envChangeNeedsSecret);
  }

  $apiEnvField.on('change', updateTestButtonState);
  $apiUrlOverrideField.on('change input', updateTestButtonState);
  $apiSecretField.on('input change', updateTestButtonState);

  updateTestButtonState();

  // Initialize dialog for messages
  var $dialog = $('<div id="forumpay-dialog" title="ForumPay Notification" style="display: none;"></div>').appendTo('body');
  $dialog.dialog({
    'dialogClass': 'wp-dialog',
    'modal': true,
    'autoOpen': false,
    'draggable': false,
    'closeOnEscape': true,
    'width': 600,
    'closeText': '',
    'buttons': {}
  });

  // Initialize autoconfigure webhook button (now rendered by PHP)
  function initializeAutoconfigureButton() {
    const autoconfigureButton = $('#woocommerce_forumpay_autoconfigure_webhook');
    if (autoconfigureButton.length > 0) {
      autoconfigureButton.on('click', function(e) {
        e.preventDefault();
        autoConfigureWebhook();
      });
    }
  }

  // Initialize test webhook button (now rendered by PHP)
  function initializeTestWebhookButton() {
    const testButton = $('#woocommerce_forumpay_test_webhook');
    const webhookUrlField = $(`#woocommerce_${gatewayId}_webhook_url`);
    
    if (testButton.length > 0 && webhookUrlField.length > 0) {
      // Add click handler for test webhook button
      testButton.on('click', function(e) {
        e.preventDefault();
        testWebhook();
      });
      
      // Initially disable the test button if webhook URL is empty
      updateTestButtonState();
      
      // Update button state when webhook URL changes
      webhookUrlField.on('input change', function() {
        updateTestButtonState();
      });
    }
  }

  // Initialize test API credentials button
  function initializeTestApiCredentials() {
    const apiTestButton = $('#woocommerce_forumpay_api_test');
    
    if (apiTestButton.length > 0) {
      apiTestButton.on('click', function(e) {
        e.preventDefault();
        testApiCredentials();
      });
    }
  }

  // Test webhook functionality (only tests, doesn't change value)
  function testWebhook() {
    const webhookUrl = $(`#woocommerce_${gatewayId}_webhook_url`).val().trim();
    
    if (!webhookUrl) {
      showDialog('Test Webhook', 
        `<div class="notice notice-error inline">
          <p><span class="dashicons dashicons-no-alt" style="color: #d63638; margin-right: 5px;"></span><strong>No Webhook URL</strong></p>
          <p>Please enter a webhook URL before testing.</p>
        </div>`);
      return;
    }

    const $button = $('#woocommerce_forumpay_test_webhook');
    const originalText = $button.text();
    $button.prop('disabled', true);
    $button.text('Testing ...');

    $.ajax({
      url: apiUrl + '?act=ping',
      type: 'POST',
      dataType: 'json',
      headers: {
        'X-WP-Nonce': nonce,
      },
      data: JSON.stringify(getPingPayload(webhookUrl)),
      success: function(response) {
        $button.text(originalText);
        updateTestButtonState();

        const {webhookSuccess, webhookPingResponse, message} = response || {};

        if (!webhookSuccess || !webhookPingResponse) {
          showDialog('Webhook Test Results', `Server responded: ${escapeHtml(message)}`);
          return;
        }

        // Same result box as the API test, so both tests report a webhook the same way
        showDialog('Webhook Test Results', buildWebhookHtml(response));
      },
      error: function(error) {
        $button.text(originalText);
        updateTestButtonState();

        var message = error?.responseJSON?.message ?? "Unknown error occurred. Please contact support.";
        var testedUrlHtml = error?.responseJSON?.code === INVALID_URL_ERROR_CODE
          ? ''
          : `<p><strong>Tested URL:</strong> <code>${escapeHtml(webhookUrl)}</code></p>`;

        showDialog('Webhook Test Error', 
          `<div class="notice notice-error inline">
            <p><span class="dashicons dashicons-no-alt" style="color: #d63638; margin-right: 5px;"></span><strong>Webhook Test Failed</strong></p>
            <p>${escapeHtml(message)}</p>
            ${testedUrlHtml}
          </div>`);
      }
    });
  }

  // Test API credentials functionality
  function testApiCredentials() {
    const $button = $('#woocommerce_forumpay_api_test');
    const originalText = $button.text();
    $button.prop('disabled', true);
    $button.text('Testing ...');

    $.ajax({
      url: apiUrl + '?act=testCredentials',
      type: 'POST',
      dataType: 'json',
      headers: {
          'X-WP-Nonce': nonce,
      },
      data: JSON.stringify(getPingPayload($(`#woocommerce_${gatewayId}_webhook_url`).val())),
      success: function(response) {
        $button.text(originalText);
        updateTestButtonState();

        const {message, permissionsStatus, permissions} = response || {};

        const credentialsOk = response && response.message === 'OK';
        const missingPermissions = permissionsStatus === 'MISSING_PERMISSIONS';
        const isSuccess = credentialsOk && !missingPermissions;
        const statusClass = missingPermissions ? 'notice-error' : (isSuccess ? 'notice-success' : 'notice-warning');
        const iconClass = missingPermissions ? 'dashicons-no-alt' : (isSuccess ? 'dashicons-yes-alt' : 'dashicons-warning');
        const iconColor = missingPermissions ? '#d63638' : (isSuccess ? '#00a32a' : '#dba617');
        const title = missingPermissions ? 'API Test Failed' : (isSuccess ? 'API Test Successful' : 'API Test Results');
        const status = missingPermissions
          ? 'This API key cannot sell'
          : (isSuccess ? 'Connected to ForumPay successfully' : 'Connection issues detected');
        const serverResponse = escapeHtml(credentialsOk ? message : (message || 'Unknown response'));

        const content = `<div class="notice ${statusClass} inline">
          <p><span class="dashicons ${iconClass}" style="color: ${iconColor}; margin-right: 5px;"></span><strong>${title}</strong></p>
          <p><strong>Server Response:</strong> ${serverResponse}</p>
          <p><strong>API Status:</strong> ${status}</p>
        </div>${buildPermissionsNoticeHtml(permissionsStatus, permissions)}${buildWebhookHtml(response)}`;

        showDialog('API Test Results', content);
      },
      error: function(error) {
        $button.text(originalText);
        updateTestButtonState();

        var message = error?.responseJSON?.message ?? "Unknown error occurred. Please contact support.";

        showDialog('API Test Error', 
          `<div class="notice notice-error inline">
            <p><span class="dashicons dashicons-no-alt" style="color: #d63638; margin-right: 5px;"></span><strong>API Test Failed</strong></p>
            <p>${escapeHtml(message)}</p>
          </div>`);
      }
    });
  }

  // Auto configure webhook functionality (moved from the old button)
  function autoConfigureWebhook() {
    const $button = $('#woocommerce_forumpay_autoconfigure_webhook');
    const originalText = $button.text();
    $button.prop('disabled', true);
    $button.text('Testing webhook URLs via ForumPay API...');

    // Get current domain
    var baseUrl = window.location.origin;

    // Debug with proxy
    if (window?.forumpayDebugBaseUrl) {
      baseUrl = window.forumpayDebugBaseUrl
    }

    // Define URLs to test
    var urlsToTest = [
      {
        name: 'Legacy Format',
        url: baseUrl + '/?wc-api=wc_forumpay&act=webhook'
      },
      {
        name: 'New Format',   
        url: baseUrl + '/wp-json/wc-api/wc_forumpay?act=webhook'
      }
    ];
    
    // Test each URL via ForumPay API
    var testResults = [];
    var workingUrl = null;
    var completedTests = 0;
    
    urlsToTest.forEach(function(urlInfo, index) {
      $.ajax({
        url: apiUrl + '?act=ping',
        type: 'POST',
        dataType: 'json',
        headers: {
          'X-WP-Nonce': nonce,
        },
        data: JSON.stringify(getPingPayload(urlInfo.url)),
        success: function(response) {
          completedTests++;
          
          const {webhookSuccess, webhookPingResponse, message} = response || {};
          const {status, duration} = webhookPingResponse || {};
          
          if (webhookSuccess === 'OK' || webhookSuccess === true) {
            isWorking = true;
          } else {
            isWorking = false;
          }
          
          var testResult = {
            name: urlInfo.name,
            url: urlInfo.url,
            working: isWorking,
            webhookSuccess: webhookSuccess,
            status: status,
            duration: duration,
            message: message
          };
          
          testResults.push(testResult);
          
          if (testResult.working && !workingUrl) {
            workingUrl = urlInfo.url;
            // Auto-fill the working URL
            $('#woocommerce_forumpay_webhook_url').val(urlInfo.url);
            // Update test button state after setting the value
            updateTestButtonState();
          }
          
          // Check if all tests are complete
          if (completedTests === urlsToTest.length) {
            showFinalResults();
          }
        },
        error: function(error) {
          completedTests++;
          
          var testResult = {
            name: urlInfo.name,
            url: urlInfo.url,
            working: false,
            error: error?.responseJSON?.message || 'Request failed',
            errorDetails: error
          };
          
          testResults.push(testResult);
          
          // Check if all tests are complete
          if (completedTests === urlsToTest.length) {
            showFinalResults();
          }
        }
      });
    });
    
    // Function to show final results
    function showFinalResults() {
      updateTestButtonState();
      
      if (workingUrl) {
        $button.text('Webhook Configured!');
        $button.removeClass('button-secondary').addClass('button-primary');
        
        const content = `<div class="notice notice-success inline">
          <p><span class="dashicons dashicons-yes-alt" style="color: #00a32a; margin-right: 5px;"></span><strong>Webhook Auto-Configuration Successful</strong></p>
          <p><strong>Working Endpoint Found:</strong></p>
          <p><code>${workingUrl}</code></p>
          <p><strong>Test Results:</strong></p>
          ${testResults.map(result => 
            `<p><span class="dashicons ${result.working ? 'dashicons-yes-alt' : 'dashicons-no-alt'}" style="color: ${result.working ? '#00a32a' : '#d63638'}; margin-right: 5px;"></span> 
            <strong>${result.name}:</strong> ${result.working ? 'Working' : 'Failed'}
            ${result.status ? `<br><small>Status: ${result.status}</small>` : ''}
            </p>`
          ).join('')}
          <p><small>This URL has been automatically set in the webhook field above.</small></p>
        </div>`;
        
        showDialog('Webhook Auto-Configuration', content);
        return;
      }

      $button.text('No Working Endpoints Found');
      $button.removeClass('button-secondary').addClass('button-secondary');
      
      const content = `<div class="notice notice-error inline">
        <p><span class="dashicons dashicons-no-alt" style="color: #d63638; margin-right: 5px;"></span><strong>No Working Webhook Endpoints Found</strong></p>
        <p><strong>Test Results:</strong></p>
        ${testResults.map(result => 
          `<p><span class="dashicons dashicons-no-alt" style="color: #d63638; margin-right: 5px;"></span> 
          <strong>${result.name}:</strong> Failed - ${result.error || 'No response'}</p>`
        ).join('')}
        <p><small>Please check your server configuration and ensure the webhook endpoints are accessible.</small></p>
      </div>`;
      
      showDialog('Webhook Test Failed', content);
      
      // Reset button after delay
      setTimeout(function() {
        $button.text(originalText);
        $button.removeClass('button-primary button-secondary').addClass('button-secondary');
        updateTestButtonState();
      }, 3000);
    }
  }

  function initializeFieldHandlers(field) {
    $(`#woocommerce_${gatewayId}_${field}`).change(() => {
      togglePaymentOptions(field);
    });

    $(`#woocommerce_${gatewayId}_${field}_modify_order_total`).change(() => {
      toggleModifyOrderDescription(field);
    });
  }

  // Toggle visibility of payment options
  function togglePaymentOptions(field) {
    const isChecked = $(`#woocommerce_${gatewayId}_${field}`).is(':checked');

    $(`#woocommerce_${gatewayId}_${field}_threshold`).closest('tr').toggle(isChecked);
    $(`#woocommerce_${gatewayId}_${field}_modify_order_total`).closest('tr').toggle(isChecked);

    validateThreshold(field, isChecked);
    // Ensure dependent fields are updated based on current state
    toggleModifyOrderDescription(field);
  }

  function validateThreshold(field, isChecked) {
    const thresholdElement = $(`#woocommerce_${gatewayId}_${field}_threshold`);

    if (thresholdElement.length === 0) {
      return;
    }

    if (field === 'accept_underpayment' && isChecked) {
      thresholdElement.attr('pattern', '^(?!0+(\\.0{1,2})?$)(\\d{1,2})(\\.\\d{1,2})?$');
      thresholdElement.attr('title', 'Please enter a valid percentage between 0 and 100 or leave blank to accept any underpayment amount.');
    }

    if (field === 'accept_overpayment' && isChecked) {
      thresholdElement.attr('pattern', '^(?!0+(\\.0{1,2})?$)(\\d{1,2})(\\.\\d{1,2})?$');
      thresholdElement.attr('title', 'Please enter a valid percentage between 0 and 100 or leave blank to accept any overpayment amount.');
    }

    if (!isChecked) {
      thresholdElement.removeAttr('pattern');
      thresholdElement.removeAttr('title');
    }

    thresholdElement.on('blur', function () {
        this.value = this.value.trim();
        const value = this.value;

        if (!isNaN(value) && value !== '') {
          const floatValue = Number(value);
          const decimals = (value.split('.')[1] || '').length;

          if (decimals > 2) {
            this.value = floatValue.toFixed(2);
          }
        }

        if (/^0\d+/.test(value) || parseFloat(value) === 0) {
          this.value = 0;
        }
    });
  }

  // Toggle visibility of additional description based on the modify order total checkbox
  function toggleModifyOrderDescription(field) {
    const isModifyOrderChecked = $(`#woocommerce_${gatewayId}_${field}_modify_order_total`).is(':checked');
    const isModifyOrderVisible = $(`#woocommerce_${gatewayId}_${field}_modify_order_total`).is(':visible');
    $(`#woocommerce_${gatewayId}_${field}_modify_order_total_description`).closest('tr').toggle(isModifyOrderVisible && isModifyOrderChecked);
    $(`#woocommerce_${gatewayId}_${field}_modify_order_total_description`).prop('required', isModifyOrderVisible && isModifyOrderChecked);
  }

  // List of fields to apply dynamic behavior
  const fields = [
    'accept_underpayment',
    'accept_overpayment',
    'accept_latepayment',
  ];

  fields.forEach(field => {
    togglePaymentOptions(field);
    initializeFieldHandlers(field);
  });

  // Initialize buttons
  initializeAutoconfigureButton();
  initializeTestWebhookButton();
  initializeTestApiCredentials();

  // Initial update of button states
  updateTestButtonState();

  // Toggle merchant notice based on fee payer selection
  function toggleMerchantNotice() {
    const value = $(`#woocommerce_${gatewayId}_network_processing_fee_paid_by`).val();
    $(`#woocommerce_${gatewayId}_network_processing_fee_paid_by_merchant_notice`).toggle(value === 'merchant');
  }

  $(`#woocommerce_${gatewayId}_network_processing_fee_paid_by`).change(toggleMerchantNotice);
  toggleMerchantNotice();

  // Show messages in dialog
  function showDialog(title, message) {
    $dialog.dialog('option', 'title', title);
    $dialog.html(message);
    $dialog.dialog('open');
  }
});
