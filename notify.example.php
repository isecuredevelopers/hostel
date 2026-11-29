<?php
// Example notification helper template (copy to notify.php if used, or configure via env vars)

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/whatsapp_api_config.php';
require_once __DIR__ . '/includes/fast2sms_api_config.php';

$whatsapp_api_url = 'https://graph.facebook.com/v19.0';
$whatsapp_access_token = getenv('WA_ACCESS_TOKEN') ?: '';
$whatsapp_phone_number_id = getenv('WA_PHONE_NUMBER_ID') ?: '';
$whatsapp_app_secret = getenv('META_APP_SECRET') ?: '';
$whatsapp_business_account_id = getenv('WA_BUSINESS_ACCOUNT_ID') ?: '';
$whatsapp_app_id = getenv('META_APP_ID') ?: '';
$whatsapp_business_id = getenv('META_BUSINESS_ID') ?: '';

$default_whatsapp_number = getenv('DEFAULT_WA_NUMBER') ?: '';
$default_sms_number = getenv('DEFAULT_SMS_NUMBER') ?: '';
