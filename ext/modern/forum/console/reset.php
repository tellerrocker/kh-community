<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\console;

use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** Notausgang: php bin/phpbbcli.php modern-forum:reset-login NAME */
class reset extends \phpbb\console\command\command
{
	protected $db;
	protected $security;
	protected $users_table;

	public function __construct(\phpbb\user $user, \phpbb\db\driver\driver_interface $db, \modern\forum\core\security $security, $users_table)
	{
		$this->db = $db;
		$this->security = $security;
		$this->users_table = $users_table;
		parent::__construct($user);
	}

	protected function configure()
	{
		$this->setName('modern-forum:reset-login')
			->setDescription('Modern Forum: remove the second factor and all passkeys of a member')
			->addArgument('username', InputArgument::REQUIRED);
	}

	protected function execute(InputInterface $input, OutputInterface $output)
	{
		$clean = utf8_clean_string(htmlspecialchars($input->getArgument('username'), ENT_COMPAT, 'UTF-8'));
		$result = $this->db->sql_query('SELECT user_id FROM ' . $this->users_table . " WHERE username_clean = '" . $this->db->sql_escape($clean) . "'");
		$user_id = (int) $this->db->sql_fetchfield('user_id');
		$this->db->sql_freeresult($result);
		if (!$user_id)
		{
			$output->writeln('<error>' . $this->user->lang('NO_USER') . '</error>');
			return 1;
		}
		$this->security->reset($user_id);
		$output->writeln('<info>OK</info>');
		return 0;
	}
}
