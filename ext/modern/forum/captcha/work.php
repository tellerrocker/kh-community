<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\captcha;

/**
 * Spamschutz ohne Rätsel: Der Browser löst still eine Rechenaufgabe, die für einen Menschen
 * unmerklich und für Massenanmeldungen teuer ist. Dazu ein Feld, das nur Programme ausfüllen,
 * und eine Mindestzeit. Es werden keine Daten an Dritte übertragen.
 */
class work extends \phpbb\captcha\plugins\captcha_abstract
{
	const MIN_SECONDS = 3;

	public function is_available()
	{
		return true;
	}

	public static function get_name()
	{
		return 'MF_CAPTCHA_NAME';
	}

	public function get_generator_class()
	{
		throw new \Exception('No generator class given.');
	}

	public function execute()
	{
	}

	public function execute_demo()
	{
	}

	public function generate_code()
	{
		parent::generate_code();
		$this->stamp();
	}

	public function regenerate_code()
	{
		parent::regenerate_code();
		$this->stamp();
	}

	public function new_attempt()
	{
		parent::new_attempt();
		$this->stamp();
	}

	/** In der Spalte „seed“ steht, wann die Aufgabe gestellt wurde */
	protected function stamp()
	{
		global $db, $user;

		$this->seed = time();
		$db->sql_query('UPDATE ' . CONFIRM_TABLE . ' SET seed = ' . (int) $this->seed . "
			WHERE confirm_id = '" . $db->sql_escape($this->confirm_id) . "' AND session_id = '" . $db->sql_escape($user->session_id) . "'");
	}

	protected function bits()
	{
		global $config;

		return min(22, max(10, (int) $config['mf_spam_bits']));
	}

	public static function solves($challenge, $nonce, $bits)
	{
		if (!preg_match('/^\d{1,12}$/', $nonce))
		{
			return false;
		}
		$hash = unpack('N', hash('sha256', $challenge . ':' . $nonce, true))[1];
		return ($hash >> (32 - $bits)) === 0;
	}

	public function check_code()
	{
		global $request;

		return $request->variable('mf_website', '', true) === ''
			&& time() - $this->seed >= self::MIN_SECONDS
			&& self::solves($this->confirm_id . ':' . $this->code, $this->confirm_code, $this->bits());
	}

	public function validate()
	{
		global $user;

		return parent::validate() ? $user->lang('MF_CAPTCHA_FAILED') : false;
	}

	public function get_template()
	{
		global $template;

		if ($this->is_solved())
		{
			return false;
		}
		$template->assign_vars([
			'CONFIRM_ID'		=> $this->confirm_id,
			'S_CONFIRM_CODE'	=> true,
			'S_TYPE'			=> $this->type,
			'MF_CHALLENGE'		=> $this->confirm_id . ':' . $this->code,
			'MF_BITS'			=> $this->bits(),
			'MF_WAIT'			=> self::MIN_SECONDS + 1,
		]);
		return '@modern_forum/captcha_work.html';
	}

	public function get_demo_template($id)
	{
		return '@modern_forum/captcha_work_acp.html';
	}
}
