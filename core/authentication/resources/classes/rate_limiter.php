<?php
/*
	FusionPBX
	Version: MPL 1.1

	The contents of this file are subject to the Mozilla Public License Version
	1.1 (the "License"); you may not use this file except in compliance with
	the License. You may obtain a copy of the License at
	http://www.mozilla.org/MPL/

	Software distributed under the License is distributed on an "AS IS" basis,
	WITHOUT WARRANTY OF ANY KIND, either express or implied. See the License
	for the specific language governing rights and limitations under the
	License.

	The Original Code is FusionPBX

	The Initial Developer of the Original Code is
	Mark J Crane <markjcrane@fusionpbx.com>
	Portions created by the Initial Developer are Copyright (C) 2026
	the Initial Developer. All Rights Reserved.

	Contributor(s):
	Mark J Crane <markjcrane@fusionpbx.com>
*/

/**
 * rate_limiter class
 *
 * Provides login attempt rate limiting to prevent brute force attacks
 */
class rate_limiter {

	public $message;

	private $database;
	private $settings;
	private $domain_uuid;

	/**
	 * Constructor for the class
	 *
	 * @param settings $settings The settings object
	 */
	public function __construct(settings $settings) {
		//set domain uuid
		$this->domain_uuid = $settings->get_domain_uuid() ?? $_SESSION['domain_uuid'] ?? null;

		//set objects
		$this->database = $settings->database() ?? database::new();
		$this->settings = $settings;
		$this->message = 'not limited';
	}

	/**
	 * Check if a login attempt should be rate limited
	 *
	 * @param string $username The username attempting to login
	 * @param string $remote_address The IP address of the client
	 * @return bool True if rate limited, false otherwise
	 */
	public function check_limit($username, $remote_address): bool {
		//get rate limiting settings
		$rate_limit_enabled = $this->settings->get('login', 'rate_limit_enabled', false);

		//if rate limiting is disabled, allow the attempt
		if (!$rate_limit_enabled) {
			return false;
		}

		//get configuration values with defaults
		$max_attempts = (int)$this->settings->get('login', 'rate_limit_max_attempts', 5);
		$time_window_minutes = (int)$this->settings->get('login', 'rate_limit_time_window', 15);

		//ensure reasonable values
		if ($max_attempts < 1) $max_attempts = 5;
		if ($time_window_minutes < 1) $time_window_minutes = 15;

		//check for recent failed attempts
		$failed_attempts = $this->get_failed_attempt_count($username, $remote_address, $time_window_minutes);

		//check if limit exceeded
		if ($failed_attempts >= $max_attempts) {
			$this->message = "Too many failed login attempts. Please try again in {$time_window_minutes} minutes.";
			return true;
		}

		//allow the attempt
		return false;
	}

	/**
	 * Get the count of failed login attempts for a username/IP combination
	 *
	 * @param string $username The username
	 * @param string $remote_address The IP address
	 * @param int $time_window_minutes The time window in minutes
	 * @return int The number of failed attempts
	 */
	private function get_failed_attempt_count($username, $remote_address, $time_window_minutes) {
		//calculate the time threshold
		$time_threshold = date('Y-m-d H:i:s', time() - ($time_window_minutes * 60));

		//build the query
		$sql = "select attempt_count ";
		$sql .= "from v_user_logs ";
		$sql .= "where result = 'failure' ";
		$sql .= "and type = 'login' ";
		$sql .= "and timestamp >= :time_threshold ";

		$parameters = ['time_threshold' => $time_threshold];

		//add username filter if provided
		if (!empty($username)) {
			$sql .= "and lower(username) = lower(:username) ";
			$parameters['username'] = $username;
		}

		//add IP address filter
		if (!empty($remote_address)) {
			$sql .= "and remote_address = :remote_address ";
			$parameters['remote_address'] = $remote_address;
		}

		//add domain filter if available
		if (!empty($this->domain_uuid)) {
			$sql .= "and domain_uuid = :domain_uuid ";
			$parameters['domain_uuid'] = $this->domain_uuid;
		}

		//execute the query
		$result = $this->database->select($sql, $parameters, 'column');

		//return the count
		return isset($result) ? (int)$result : 0;
	}

	/**
	 * Get rate limiting status for display purposes
	 *
	 * @param string $username The username
	 * @param string $remote_address The IP address
	 * @return array Status information
	 */
	public function get_status($username, $remote_address): array {
		$rate_limit_enabled = $this->settings->get('login', 'rate_limit_enabled', false);

		if (!$rate_limit_enabled) {
			return ['enabled' => false];
		}

		$max_attempts = (int)$this->settings->get('login', 'rate_limit_max_attempts', 5);
		$time_window_minutes = (int)$this->settings->get('login', 'rate_limit_time_window', 15);

		$failed_attempts = $this->get_failed_attempt_count($username, $remote_address, $time_window_minutes);

		return [
			'enabled' => true,
			'message' => $this->message,
			'max_attempts' => $max_attempts,
			'time_window_minutes' => $time_window_minutes,
			'failed_attempts' => $failed_attempts,
			'remaining_attempts' => max(0, $max_attempts - $failed_attempts)
		];
	}

	/**
	 * Clear rate limiting for a specific username/IP combination
	 * This can be used by administrators to unlock accounts
	 *
	 * @param string $username The username
	 * @param string $remote_address The IP address
	 * @return bool Success status
	 */
	public function clear_limit($username, $remote_address) {
		//This is a placeholder for future implementation
		//Could be used to delete old log entries or reset counters
		return true;
	}
}

?>