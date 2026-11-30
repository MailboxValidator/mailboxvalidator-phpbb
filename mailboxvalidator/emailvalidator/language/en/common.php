<?php
/**
 *
 * MailboxValidator Email Validator. An extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2024, MailboxValidator, https://mailboxvalidator.com
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

if (!defined('IN_PHPBB'))
{
	exit;
}

if (empty($lang) || !is_array($lang))
{
	$lang = array();
}

// DEVELOPERS PLEASE NOTE
//
// All language files should use UTF-8 as their encoding and the files must not contain a BOM.
//
// Placeholders can now contain order information, e.g. instead of
// 'Page %s of %s' you can (and should) write 'Page %1$s of %2$s', this allows
// translators to re-order the output of data while ensuring it remains correct
//
// You do not need this where single placeholders are used, e.g. 'Message %d' is fine
// equally where a string contains only two placeholders which are used to wrap text
// in a url you again do not need to specify an order e.g., 'Click %sHERE%s' is fine
//
// Some characters you may want to copy&paste:
// ’ » “ ” …
//

$lang = array_merge($lang, array(

	// 'EMAILVALIDATOR_HELLO'		=> 'Hello %s!',
	// 'EMAILVALIDATOR_GOODBYE'		=> 'Goodbye %s!',

	'EMAILVALIDATOR_EVENT'		=> ' :: Emailvalidator Event :: ',
	
	'ACP_MBV_SETTINGS_APIKEY_LABEL'	=> 'API Key',
	'ACP_MBV_SETTINGS_APIKEY_DESC'	=> 'Please enter the API key got from ',
	
	// Error log entries: written when the MailboxValidator service cannot be used and a registration is let through
	'LOG_MBV_FAIL_UNREACHABLE'	=> '<strong>MailboxValidator Email Validator: API unreachable (timeout or connection error). Registrations are being allowed without validation.</strong>',
	'LOG_MBV_FAIL_BAD_RESPONSE'	=> '<strong>MailboxValidator Email Validator: unexpected response from the API. Registrations are being allowed without validation.</strong>',
	'LOG_MBV_FAIL_10000'		=> '<strong>MailboxValidator Email Validator: API reported a missing parameter (error 10000). Registrations are being allowed without validation.</strong>',
	'LOG_MBV_FAIL_10001'		=> '<strong>MailboxValidator Email Validator: API key not found (error 10001). Check the API key in the extension settings. Registrations are being allowed without validation.</strong>',
	'LOG_MBV_FAIL_10002'		=> '<strong>MailboxValidator Email Validator: API key disabled (error 10002). Registrations are being allowed without validation.</strong>',
	'LOG_MBV_FAIL_10003'		=> '<strong>MailboxValidator Email Validator: API key expired (error 10003). Registrations are being allowed without validation.</strong>',
	'LOG_MBV_FAIL_10004'		=> '<strong>MailboxValidator Email Validator: insufficient API credits (error 10004). Registrations are being allowed without validation.</strong>',
	'LOG_MBV_FAIL_10005'		=> '<strong>MailboxValidator Email Validator: API returned an unknown error (error 10005). Registrations are being allowed without validation.</strong>',
	'LOG_MBV_FAIL_OTHER'		=> '<strong>MailboxValidator Email Validator: API returned an unrecognised error (code %s). Registrations are being allowed without validation.</strong>',

	'ACP_MBV_VALID_EMAIL'	=> 'Valid Email Validator',
	'ACP_MBV_DISPOSABLE_EMAIL'	=> 'Disposable Email Validator',
	'ACP_MBV_FREE_EMAIL'	=> 'Free Email Validator',

));
