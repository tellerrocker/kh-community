<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\console;

use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/** Große Foren auf einen Schlag: php bin/phpbbcli.php modern-forum:index */
class index extends \phpbb\console\command\command
{
	protected $index;

	public function __construct(\phpbb\user $user, \modern\forum\core\index $index)
	{
		$this->index = $index;
		parent::__construct($user);
	}

	protected function configure()
	{
		$this->setName('modern-forum:index')
			->setDescription('Modern Forum: add all posts to the full-text search')
			->addOption('fresh', null, InputOption::VALUE_NONE, 'Empty the index first');
	}

	protected function execute(InputInterface $input, OutputInterface $output)
	{
		if ($input->getOption('fresh'))
		{
			$this->index->clear();
		}
		while ($this->index->progress() < 100)
		{
			$this->index->build(5);
			$output->writeln($this->index->progress() . ' %');
		}
		return 0;
	}
}
