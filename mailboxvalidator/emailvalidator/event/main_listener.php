<?php
/**
 *
 * MailboxValidator Email Validator. An extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2023, MailboxValidator, https://mailboxvalidator.com
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace mailboxvalidator\emailvalidator\event;

/**
 * @ignore
 */
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * MailboxValidator Email Validator Event listener.
 *
 * Failure policy
 * --------------
 * The forum must keep working when MailboxValidator is unavailable, so any problem
 * with the service itself (unreachable, bad response, invalid/disabled/expired key,
 * insufficient credits, missing parameter, unknown error) FAILS OPEN: the registration
 * is allowed. Only a service-wide failure (see mbv_fail_open()) skips the remaining checks of
 * that registration; an error on a single call skips just that check. Each such
 * failure is written to the phpBB error log (at most once per hour per kind of failure)
 * so the board owner can see that validation has stopped working.
 *
 * A problem with the EMAIL ADDRESS (error 10006, invalid email syntax) is not a service
 * failure; that registration is rejected as invalid.
 *
 * The phpbb_mbv_* methods return true/false for a definite answer and null when the
 * answer could not be determined.
 */
class main_listener implements EventSubscriberInterface
{
	/** Seconds between two log entries for the same kind of API failure. */
	const FAIL_LOG_INTERVAL = 3600;

	/** API error code: invalid email syntax (free/disposable APIs only). */
	const ERR_INVALID_SYNTAX = 10006;

	public static function getSubscribedEvents()
	{
		return array(
			'core.user_setup'				=> 'load_language_on_setup',
			'core.user_add_modify_data'		=> 'check_newuser',
		);
	}

	/* @var \phpbb\config\config */
	protected $config;

	/* @var \phpbb\log\log_interface */
	protected $log;

	/* @var \phpbb\cache\driver\driver_interface */
	protected $cache;

	/* @var \phpbb\user */
	protected $user;

	/** @var bool True when a service-wide failure (unreachable, key/credit problem) occurred during the current check */
	protected $api_failed = false;

	/** @var bool True when the API rejected the email address itself (error 10006) */
	protected $email_rejected = false;

	/**
	 * Constructor
	 *
	 * @param \phpbb\config\config						$config		Config object
	 * @param \phpbb\log\log_interface					$log		Log object
	 * @param \phpbb\cache\driver\driver_interface		$cache		Cache driver
	 * @param \phpbb\user								$user		User object
	 */
	public function __construct(\phpbb\config\config $config, \phpbb\log\log_interface $log, \phpbb\cache\driver\driver_interface $cache, \phpbb\user $user)
	{
		$this->config = $config;
		$this->log = $log;
		$this->cache = $cache;
		$this->user = $user;
	}

	/**
	 * Load common language files during user setup
	 *
	 * @param \phpbb\event\data	$event	Event object
	 */
	public function load_language_on_setup($event)
	{
		$lang_set_ext = $event['lang_set_ext'];
		$lang_set_ext[] = array(
			'ext_name' => 'mailboxvalidator/emailvalidator',
			'lang_set' => 'common',
		);
		$event['lang_set_ext'] = $lang_set_ext;
	}

	/**
	 * Send a request to the MailboxValidator API and return the raw response body.
	 * The query string is built with http_build_query() so the API key and email
	 * are always URL-encoded (e.g. "+" and "&" in an address cannot alter the request).
	 *
	 * @param string	$path			API path after /v2/, e.g. 'validation/single'
	 * @param string	$emailAddress	The entered email address.
	 * @param string	$api_key		The MailboxValidator API Key.
	 * @return string|false				Response body, or false on connection failure/timeout
	 */
	protected function mbv_fetch($path, $emailAddress, $api_key)
	{
		$query = http_build_query(array(
			'key'		=> str_replace(' ', '', $api_key),
			'email'		=> str_replace(' ', '', $emailAddress),
			'source'	=> 'phpbb',
		), '', '&', PHP_QUERY_RFC3986);

		$context = stream_context_create(array(
			'http' => array(
				'timeout'		=> 5,	// do not let registration hang if the API is slow
				'ignore_errors'	=> true,	// still read the JSON error body on HTTP 4xx/5xx
			),
		));

		return @file_get_contents('https://api.mailboxvalidator.com/v2/' . $path . '?' . $query, false, $context);
	}

	/**
	 * Call the API and classify the outcome.
	 *
	 * @return array|null	Decoded response on success. null when the answer is unknown
	 *						(service failure: $api_failed is set and the failure is logged)
	 *						or when the address was rejected as invalid ($email_rejected is set).
	 */
	protected function mbv_query($path, $emailAddress, $api_key)
	{
		$body = $this->mbv_fetch($path, $emailAddress, $api_key);

		if ($body === false || $body === '')
		{
			$this->mbv_fail_open('UNREACHABLE');
			return null;
		}

		$data = json_decode($body, true);

		if (!is_array($data))
		{
			$this->mbv_fail_open('BAD_RESPONSE');
			return null;
		}

		if (array_key_exists('error', $data))
		{
			$code = (is_array($data['error']) && isset($data['error']['error_code'])) ? (int) $data['error']['error_code'] : 0;

			if ($code === self::ERR_INVALID_SYNTAX)
			{
				// Problem with the address itself, not with the service.
				$this->email_rejected = true;
				return null;
			}

			// 10000 missing parameter, 10001 key not found, 10002 key disabled,
			// 10003 key expired, 10004 insufficient credits, 10005 unknown error
			$this->mbv_fail_open(($code >= 10000 && $code <= 10005) ? (string) $code : 'OTHER', $code);
			return null;
		}

		return $data;
	}

	/**
	 * Record that the service could not give an answer and the registration is being let through.
	 * Writes to the phpBB error log, at most once per FAIL_LOG_INTERVAL per kind of failure.
	 *
	 * @param string	$reason		UNREACHABLE, BAD_RESPONSE, 10000-10005 or OTHER
	 * @param int		$code		The API error code (only used for OTHER)
	 */
	protected function mbv_fail_open($reason, $code = 0)
	{
		// Only a problem that affects EVERY call (service unreachable, key not found/disabled/
		// expired, no credits) makes the remaining checks pointless. An error on a single call
		// (10000, 10005, bad response...) could be provoked by one particular email address, so
		// it must not switch off the other checks: each check stands on its own.
		if (in_array($reason, array('UNREACHABLE', '10001', '10002', '10003', '10004'), true))
		{
			$this->api_failed = true;
		}

		try
		{
			$cache_key = '_mailboxvalidator_fail_' . $reason;

			if ($this->cache->get($cache_key) !== false)
			{
				return;
			}

			$this->cache->put($cache_key, 1, self::FAIL_LOG_INTERVAL);
			$this->log->add('critical', ANONYMOUS, $this->user->ip, 'LOG_MBV_FAIL_' . $reason, false, ($reason === 'OTHER') ? array($code) : array());
		}
		catch (\Exception $e)
		{
			// Never let a logging problem block a registration.
		}
	}

	/**
	 * Read a boolean field from an API result.
	 *
	 * @return bool|null	null if there is no usable result
	 */
	protected function mbv_flag($data, $key)
	{
		if (!is_array($data))
		{
			return null;
		}

		if (!array_key_exists($key, $data))
		{
			$this->mbv_fail_open('BAD_RESPONSE');
			return null;
		}

		// Accepts true/false as well as "True"/"False" strings.
		return filter_var($data[$key], FILTER_VALIDATE_BOOLEAN);
	}

	/**
	* Query MailboxValidator Single Email Validation API and return result.
	*
	* @param string	$emailAddress	The entered email address.
	* @param string	$api_key		The MailboxValidator API Key owned by website admin.
	* @return array|null			API result, or null if it could not be determined.
	*/
	public function phpbb_mbv_single($emailAddress, $api_key)
	{
		return $this->mbv_query('validation/single', $emailAddress, $api_key);
	}

	/**
	* Extract the status value from MailboxValidator Single Email Validation API result.
	*
	* @param array|null	$api_result		Result of phpbb_mbv_single().
	* @return bool|null					true valid, false invalid, null unknown.
	*/
	public function phpbb_mbv_is_valid_email($api_result)
	{
		return $this->mbv_flag($api_result, 'status');
	}

	/**
	* Extract is_role value from MailboxValidator Single Email Validation API result.
	* (Currently unused.)
	*
	* @param array|null	$api_result		Result of phpbb_mbv_single().
	* @return bool|null					true role address, false not, null unknown.
	*/
	public function phpbb_mbv_is_role($api_result)
	{
		return $this->mbv_flag($api_result, 'is_role');
	}

	/**
	* Query MailboxValidator Free Email API.
	*
	* @param string	$emailAddress	The entered email address.
	* @param string	$api_key		The MailboxValidator API Key owned by website admin.
	* @return bool|null			true free, false not free, null unknown.
	*/
	public function phpbb_mbv_is_free($emailAddress, $api_key)
	{
		return $this->mbv_flag($this->mbv_query('email/free', $emailAddress, $api_key), 'is_free');
	}

	/**
	* Query MailboxValidator Disposable Email API.
	*
	* @param string	$emailAddress	The entered email address.
	* @param string	$api_key		The MailboxValidator API Key owned by website admin.
	* @return bool|null			true disposable, false not disposable, null unknown.
	*/
	public function phpbb_mbv_is_disposable($emailAddress, $api_key)
	{
		return $this->mbv_flag($this->mbv_query('email/disposable', $emailAddress, $api_key), 'is_disposable');
	}

	/**
	* Validate User email during registration
	*
	* @param array	$event		Array with event variable values
	*/
	public function check_newuser($event)
	{
		$api_key = $this->config['mailboxvalidator_emailvalidator_apikey'];

		if (empty($api_key))
		{
			return;
		}

		$data = $event->get_data();

		if (!array_key_exists('user_row', $data) || !is_array($data['user_row']) || !array_key_exists('user_email', $data['user_row']))
		{
			return;
		}

		$email = $data['user_row']['user_email'];

		$this->api_failed = false;
		$this->email_rejected = false;

		// Checks run one at a time and stop at the first rejection, so credits are not spent
		// on later checks. A check that gets no answer is skipped (never treated as "valid"),
		// the others still run. Only a service-wide failure (unreachable, key not found/disabled/
		// expired, insufficient credits) skips the remaining checks, because they would hit the
		// same problem and each attempt could cost a full timeout.
		if ($this->config['mailboxvalidator_emailvalidator_valid_email_on_off'] == 1)
		{
			$is_valid_email = $this->phpbb_mbv_is_valid_email($this->phpbb_mbv_single($email, $api_key));

			if ($is_valid_email === false || $this->email_rejected)
			{
				trigger_error('The email entered is invalid.');
			}

			if ($this->api_failed)
			{
				return;
			}
		}

		if ($this->config['mailboxvalidator_emailvalidator_disposable_on_off'] == 1)
		{
			$is_disposable = $this->phpbb_mbv_is_disposable($email, $api_key);

			if ($this->email_rejected)
			{
				trigger_error('The email entered is invalid.');
			}

			if ($is_disposable === true)
			{
				trigger_error('Detected disposable email address entered.');
			}

			if ($this->api_failed)
			{
				return;
			}
		}

		if ($this->config['mailboxvalidator_emailvalidator_free_on_off'] == 1)
		{
			$is_free = $this->phpbb_mbv_is_free($email, $api_key);

			if ($this->email_rejected)
			{
				trigger_error('The email entered is invalid.');
			}

			if ($is_free === true)
			{
				trigger_error('Detected free email address entered.');
			}
		}
	}
}
