<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Count the size of project folders, and report sizes per project and owner.
 *
 * Usage:
 *   php index.php cli/project_storage/update [options]
 *   php index.php cli/project_storage/report [--top=20] [--csv=/path/projects.csv]
 */
class Project_storage extends CI_Controller
{
	const BATCH = 500;

	public function __construct()
	{
		parent::__construct();

		if (php_sapi_name() !== 'cli') {
			show_error('This script can only be run from command line');
			exit(1);
		}

		$this->load->database();
		$this->load->helper(array('hash', 'file'));
		$this->load->model('Editor_model');
		$this->load->model('Project_storage_model');
		$this->db->save_queries = false;
	}

	public function index()
	{
		$this->print_usage();
	}

	/**
	 * Count project folders and save the sizes
	 */
	public function update()
	{
		$options = $this->parse_arguments(array('project-id' => null, 'after-id' => 0, 'limit' => 0, 'missing' => false));
		$this->require_table();

		$last_id = $options['after-id'];
		$count = 0;
		$size = 0;
		$failed = 0;
		$start = microtime(true);

		while (true) {
			$batch = $options['limit'] > 0 ? min(self::BATCH, $options['limit'] - $count) : self::BATCH;
			$ids = $batch > 0 ? $this->get_project_ids($options, $last_id, $batch) : array();
			if (!$ids) {
				break;
			}

			foreach ($ids as $sid) {
				try {
					$result = $this->Project_storage_model->update($sid);
					$size += $result['size'];
				} catch (Throwable $e) {
					$failed++;
					fwrite(STDERR, "Project {$sid}: {$e->getMessage()}\n");
				}
				$last_id = $sid;
				$count++;
				if ($count % 5000 === 0) {
					fwrite(STDERR, "Counted {$count} projects, last ID {$last_id}\n");
				}
			}

			if ($options['project-id'] !== null) {
				break;
			}
		}

		if ($options['project-id'] !== null && $count === 0) {
			$this->fail('Project not found: ' . $options['project-id']);
		}

		printf("Projects counted: %d (%s) in %.1f seconds\n", $count - $failed, $this->format_size($size), microtime(true) - $start);
		if ($options['limit'] > 0 && $this->get_project_ids($options, $last_id, 1)) {
			echo "More projects are left. Continue with --after-id={$last_id}\n";
		}
		if ($failed > 0) {
			$this->fail("{$failed} project(s) could not be counted.");
		}
	}

	/**
	 * Show totals, the largest projects and owners
	 */
	public function report()
	{
		$options = $this->parse_arguments(array('top' => 20, 'csv' => null));
		$this->require_table();

		$totals = $this->Project_storage_model->get_totals();
		echo "Projects: {$totals['projects']}, counted: {$totals['counted']}\n";
		echo 'Total size: ' . $this->format_size($totals['size_bytes']) . "\n";
		if ($totals['counted'] > 0) {
			echo 'Oldest count: ' . date('Y-m-d H:i', $totals['oldest']) . "\n";
		}
		if ($totals['counted'] < $totals['projects']) {
			echo "Some projects are not counted yet. Run cli/project_storage/update --missing\n";
		}

		echo "\nSize per owner (top {$options['top']})\n";
		$row = "%12s %9s %9s  %s\n";
		printf($row, 'Size', 'Projects', 'Files', 'Owner');
		foreach ($this->Project_storage_model->get_owner_totals($options['top']) as $owner) {
			printf($row, $this->format_size($owner['size_bytes']), $owner['projects'], $owner['file_count'], $this->owner_name($owner));
		}

		echo "\nLargest projects (top {$options['top']})\n";
		$row = "%12s %9s %9s  %-20s %s\n";
		printf($row, 'Size', 'ID', 'Files', 'Owner', 'Title');
		foreach ($this->Project_storage_model->get_largest_projects($options['top']) as $project) {
			$version = (string) $project['version_number'] !== '' ? " (version {$project['version_number']})" : '';
			printf($row, $this->format_size($project['size_bytes']), $project['sid'], $project['file_count'],
				$this->owner_name($project), $this->one_line($project['title']) . $version);
		}

		if ($options['csv'] !== null) {
			$this->write_csv($options['csv']);
		}
	}

	private function get_project_ids(array $options, $after_id, $limit)
	{
		$this->db->select('p.id')->from('editor_projects p');
		if (isset($options['project-id'])) {
			$this->db->where('p.id', $options['project-id']);
		} else {
			$this->db->where('p.id >', $after_id);
		}
		if (!empty($options['missing'])) {
			$this->db->join('project_storage s', 's.sid = p.id', 'left')->where('s.sid IS NULL', null, false);
		}
		$rows = $this->db->order_by('p.id', 'ASC')->limit($limit)->get()->result_array();
		return array_map('intval', array_column($rows, 'id'));
	}

	private function write_csv($path)
	{
		$fp = @fopen($path, 'x'); // never overwrites a file
		if (!$fp) {
			$this->fail("Could not create {$path} (the file must not exist yet)");
		}
		fputcsv($fp, array('project_id', 'idno', 'type', 'title', 'main_project_id', 'version', 'owner_id', 'owner', 'bytes', 'files', 'counted_at'), ',', '"', '');
		$last_id = 0;
		while ($projects = $this->Project_storage_model->get_projects($last_id, 1000)) {
			foreach ($projects as $p) {
				fputcsv($fp, array(
					$p['sid'], $p['idno'], $p['type'], $p['title'], $p['pid'], $p['version_number'], $p['owner_id'], $p['owner'],
					$p['size_bytes'], $p['file_count'], date('Y-m-d H:i:s', $p['changed_at']),
				), ',', '"', '');
				$last_id = $p['sid'];
			}
		}
		fclose($fp);
		echo "\nAll projects: {$path}\n";
	}

	private function parse_arguments(array $options)
	{
		global $argv;

		foreach (array_slice($argv, 2) as $arg) {
			$known = preg_match('/^--([a-z-]+)(?:=(.+))?$/', $arg, $m) && array_key_exists($m[1], $options);
			$name = $known ? $m[1] : '';
			$value = isset($m[2]) ? $m[2] : null;

			if ($arg === '--help') {
				$this->print_usage();
				exit(0);
			} elseif ($name === 'missing' && $value === null) {
				$options[$name] = true;
			} elseif ($name === 'csv' && $value !== null) {
				$options[$name] = $value;
			} elseif (in_array($name, array('project-id', 'after-id', 'limit', 'top'), true) && preg_match('/^[1-9]\d{0,9}$/', (string) $value)) {
				$options[$name] = (int) $value;
			} else {
				$this->print_usage();
				$this->fail("Unknown or invalid option: {$arg}");
			}
		}
		return $options;
	}

	private function require_table()
	{
		if (!$this->Project_storage_model->table_exists()) {
			$this->fail('Table project_storage not found. Run: php index.php cli/migrate latest');
		}
	}

	private function owner_name(array $row)
	{
		if ($row['owner'] !== null) {
			return $this->one_line($row['owner']);
		}
		return $row['owner_id'] ? "deleted user {$row['owner_id']}" : '(none)';
	}

	private function one_line($text)
	{
		return preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string) $text);
	}

	private function format_size($bytes)
	{
		$units = array('B', 'KB', 'MB', 'GB', 'TB');
		$i = 0;
		while ($bytes >= 1024 && $i < 4) {
			$bytes /= 1024;
			$i++;
		}
		return ($i === 0 ? $bytes : number_format($bytes, 1)) . ' ' . $units[$i];
	}

	private function print_usage()
	{
		echo "\nUsage:\n";
		echo "  php index.php cli/project_storage/update [options]   Count project folders and save the sizes\n";
		echo "  php index.php cli/project_storage/report [options]   Show sizes per owner and the largest projects\n";
		echo "\nOptions for update:\n";
		echo "  --project-id=<id>   Count one project only\n";
		echo "  --missing           Count only projects that were never counted\n";
		echo "  --limit=<n>         Count at most n projects (default: all)\n";
		echo "  --after-id=<id>     Start after this project ID\n";
		echo "\nOptions for report:\n";
		echo "  --top=<n>           Number of owners and projects to show (default: 20)\n";
		echo "  --csv=<path>        Save all projects to a new CSV file\n";
	}

	private function fail($message)
	{
		fwrite(STDERR, $message . "\n");
		exit(1);
	}
}
