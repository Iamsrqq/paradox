<?php
declare(strict_types=1);

// Mobile SMS OTP Gateway Configuration for JK Solutions
// Set $smsGatewayEnabled = true and add your Fast2SMS / SMS API key for live SMS delivery on mobile numbers.
$smsGatewayEnabled = false;
$smsApiProvider    = 'fast2sms'; // 'fast2sms' or 'custom_url'
$smsApiKey         = '';         // Paste your Fast2SMS API Key here
$smsCustomUrl      = '';         // Optional custom gateway URL with {PHONE} and {OTP} placeholders
