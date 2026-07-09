<?php
/**
 * DZ Web Team - InfinityFree Configuration File
 * Configure your credentials and settings below.
 */

// Your Gemini API Key - Get a free key from https://aistudio.google.com/
define('GEMINI_API_KEY', 'AQ.Ab8RN6Kffu1_cz9vqSkb42Ex20zqmt_0tsT-taKxlUkI_s655w'); 

// Email address to receive notifications when a new lead is submitted
define('ADMIN_EMAIL', 'dzwebt@gmail.com');

// Set to true to receive email notifications on form submissions (uses PHP mail)
define('ENABLE_EMAIL_NOTIFICATIONS', true);

// Name of the JSON file used to store leads (placed in a secure, hidden directory)
define('LEADS_FILE_PATH', __DIR__ . '/private/leads.json');
