<?php
// WhatsApp API Configuration for Meta (Facebook)
// Copy this file to includes/whatsapp_api_config.php on the server or set environment variables.

// Phone Number ID (used to build the API URL)
$whatsappPhoneNumberId = getenv('WA_PHONE_NUMBER_ID') ?: 'YOUR_WHATSAPP_PHONE_NUMBER_ID';
$whatsappApiUrl = 'https://graph.facebook.com/v19.0/' . $whatsappPhoneNumberId . '/messages';

// Access Token for the WhatsApp Business API. Use WA_ACCESS_TOKEN env var in production.
$whatsappApiKey = getenv('WA_ACCESS_TOKEN') ?: 'YOUR_WHATSAPP_ACCESS_TOKEN';

// WhatsApp Business phone number (for reference)
$whatsappSenderId = getenv('WA_SENDER_ID') ?: '+910000000000';

// Optional Meta / App identifiers (set via env vars where possible)
$metaAppId = getenv('META_APP_ID') ?: 'YOUR_META_APP_ID';
$metaAppSecret = getenv('META_APP_SECRET') ?: 'YOUR_META_APP_SECRET';
$whatsappBusinessAccountId = getenv('WA_BUSINESS_ACCOUNT_ID') ?: 'YOUR_WA_BUSINESS_ACCOUNT_ID';
$businessId = getenv('META_BUSINESS_ID') ?: 'YOUR_META_BUSINESS_ID';

// Note: no closing PHP tag to avoid accidental whitespace/output
