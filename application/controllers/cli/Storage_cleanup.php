<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Report and remove temporary files left in project folders. Run on demand by an admin.
 *
 * Usage:
 *   php index.php cli/storage_cleanup/report [--csv=/path/report.csv]
 *   php index.php cli/storage_cleanup/clean              (shows what would be deleted)
 *   php index.php cli/storage_cleanup/clean --confirm    (deletes)
 *
 * Run as the web server user, so that the files can be deleted.
 */
class Storage_cleanup extends CI_Controller
{
	const BATCH = 500;

	private $options = array(
		'project-id' => null,
		'after-id' => 0,
		'limit' => 0,
		'min-age' => 24,
		'csv' => null,
		'list' => false,
		'confirm' => false,
	);

	private $totals = array();
	private $failed = 0;
	private $csv = null;

	public function __construct()
	{
		parent::__construct();

		if (php_sapi_name() !== 'cli') {
			show_error('This script can only be run from command line');
			exit(1);
		}

		$this->load->database();
		$this->load->helper('hash');
		$this->load->model('Editor_model');
		$this->load->model('Project_storage_model');
		$this->load->library('Project_temp_files');
		$this->db->save_queries = false;
	}

	public function index()
	{
		$this->print_usage();
	}

	public function report()
	{
		$this->run(false);
	}

	public function clean()
	{
		$this->run(true);
	}

	private function run($clean)
	{
		$this->parse_arguments($clean);
		$delete = $clean && $this->options['confirm'];

		try {
			$this->project_temp_files->setup($this->Editor_model->get_storage_path(), $this->options['min-age']);
		} catch (Exception $e) {
			$this->fail($e->getMessage());
		}
		$this->open_csv();

		echo 'Storage folder: ' . $this->Editor_model->get_storage_path() . "\n";
		echo 'Files changed in the last ' . $this->options['min-age'] . " hour(s) are kept.\n";
		echo ($delete ? 'Deleting files.' : 'Nothing is deleted in this run.') . "\n\n";

		list($count, $last_id, $more) = $this->process_projects($clean, $delete);

		// Files that don't belong to one project
		if ($this->options['project-id'] === null) {
			$this->process_files($this->project_temp_files->find_shared_files(), '', $clean, $delete);
		}

		$this->print_totals($count, $delete);

		if ($more) {
			echo "\nMore projects are left. Continue with --after-id={$last_id}\n";
		}
		if ($this->csv) {
			fclose($this->csv);
			echo "\nFile list: {$this->options['csv']}\n";
		}
		if ($clean && !$delete) {
			echo "\nNothing was deleted. Run again with --confirm to delete.\n";
		}
		if ($this->failed > 0) {
			$this->fail("{$this->failed} file(s) could not be deleted. Run the script as the web server user.");
		}
	}

	/**
	 * @return array Number of projects checked, last project ID, whether more projects are left
	 */
	private function process_projects($clean, $delete)
	{
		$count = 0;
		$last_id = $this->options['after-id'];
		$limit = $this->options['limit'];

		while (true) {
			$size = $limit > 0 ? min(self::BATCH, $limit - $count) : self::BATCH;
			if ($size < 1) {
				$left = $this->db->select('id')->where('id >', $last_id)->limit(1)->get('editor_projects')->num_rows();
				return array($count, $last_id, $left > 0);
			}

			$this->db->select('id, idno, dirpath');
			if ($this->options['project-id'] !== null) {
				$this->db->where('id', $this->options['project-id']);
			} else {
				$this->db->where('id >', $last_id);
			}
			$projects = $this->db->order_by('id', 'ASC')->limit($size)->get('editor_projects')->result_array();

			if (!$projects && $this->options['project-id'] !== null) {
				$this->fail('Project not found: ' . $this->options['project-id']);
			}

			foreach ($projects as $project) {
				$files = $this->project_temp_files->find_project_files($project);
				$this->process_files($files, $project['id'], $clean, $delete);
				if ($delete && in_array(true, array_column($files, 'delete'), true)) {
					$this->Project_storage_model->mark_changed($project['id']);
					$this->Project_storage_model->update_changed();
				}
				$last_id = (int) $project['id'];
				$count++;
				if ($count % 5000 === 0) {
					fwrite(STDERR, "Checked {$count} projects, last ID {$last_id}\n");
				}
			}

			if ($this->options['project-id'] !== null || count($projects) < $size) {
				return array($count, $last_id, false);
			}
		}
	}

	private function process_files(array $files, $project_id, $clean, $delete)
	{
		foreach ($files as $file) {
			$result = $file['delete'] ? 'can be deleted' : 'kept';
			if ($delete && $file['delete']) {
				$result = $this->project_temp_files->delete($file) ? 'deleted' : 'failed';
				$this->failed += $result === 'failed' ? 1 : 0;
			}

			$key = $file['type'];
			if (!isset($this->totals[$key])) {
				$this->totals[$key] = array('files' => 0, 'size' => 0, 'kept_files' => 0, 'kept_size' => 0);
			}
			$prefix = in_array($result, array('kept', 'failed'), true) ? 'kept_' : '';
			$this->totals[$key][$prefix . 'files']++;
			$this->totals[$key][$prefix . 'size'] += $file['size'];

			if ($this->options['list'] || ($clean && $result !== 'kept')) {
				echo str_pad($result, 15) . str_pad($this->format_size($file['size']), 11, ' ', STR_PAD_LEFT) . '  '
					. $file['path'] . ($file['reason'] !== '' ? "  ({$file['reason']})" : '') . "\n";
			}
			if ($this->csv) {
				fputcsv($this->csv, array(
					$project_id, $file['type'], $file['path'], $file['size'],
					date('Y-m-d H:i:s', $file['mtime']), $result, $file['reason'],
				), ',', '"', '');
			}
		}
	}

	private function print_totals($count, $deleted)
	{
		$row = "%-32s %8s %12s %8s %12s\n";
		echo "\nProjects checked: {$count}\n\n";
		printf($row, 'Type', $deleted ? 'Deleted' : 'Delete', 'Size', 'Kept', 'Size');
		echo str_repeat('-', 76) . "\n";

		$sum = array('files' => 0, 'size' => 0, 'kept_files' => 0, 'kept_size' => 0);
		foreach ($this->totals as $type => $total) {
			printf($row, $type, $total['files'], $this->format_size($total['size']), $total['kept_files'], $this->format_size($total['kept_size']));
			foreach ($total as $key => $value) {
				$sum[$key] += $value;
			}
		}
		echo str_repeat('-', 76) . "\n";
		printf($row, 'Total', $sum['files'], $this->format_size($sum['size']), $sum['kept_files'], $this->format_size($sum['kept_size']));
	}

	private function parse_arguments($clean)
	{
		global $argv;

		foreach (array_slice($argv, 2) as $arg) {
			if ($arg === '--help') {
				$this->print_usage();
				exit(0);
			} elseif ($arg === '--list') {
				$this->options['list'] = true;
			} elseif ($arg === '--confirm' && $clean) {
				$this->options['confirm'] = true;
			} elseif (preg_match('/^--(project-id|limit|min-age)=([1-9]\d{0,9})$/', $arg, $m)) {
				$this->options[$m[1]] = (int) $m[2];
			} elseif (preg_match('/^--after-id=(\d{1,10})$/', $arg, $m)) {
				$this->options['after-id'] = (int) $m[1];
			} elseif (preg_match('/^--csv=(.+)$/', $arg, $m)) {
				$this->options['csv'] = $m[1];
			} else {
				// A mistyped option must not turn into a run on all projects
				$this->print_usage();
				$this->fail("Unknown or invalid option: {$arg}");
			}
		}
	}

	private function open_csv()
	{
		if ($this->options['csv'] === null) {
			return;
		}
		$this->csv = @fopen($this->options['csv'], 'x'); // never overwrites a file
		if (!$this->csv) {
			$this->fail("Could not create {$this->options['csv']} (the file must not exist yet)");
		}
		fputcsv($this->csv, array('project_id', 'type', 'path', 'bytes', 'modified', 'result', 'reason'), ',', '"', '');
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
		echo "  php index.php cli/storage_cleanup/report [options]            Show temporary files and sizes; deletes nothing\n";
		echo "  php index.php cli/storage_cleanup/clean [options]             Show what would be deleted\n";
		echo "  php index.php cli/storage_cleanup/clean --confirm [options]   Delete the files\n";
		echo "\nOptions:\n";
		echo "  --project-id=<id>   Check one project only\n";
		echo "  --limit=<n>         Check at most n projects (default: all)\n";
		echo "  --after-id=<id>     Start after this project ID\n";
		echo "  --min-age=<hours>   Keep files changed in the last n hours (default: 24)\n";
		echo "  --list              Show every file, also those that are kept\n";
		echo "  --csv=<path>        Save the list of files to a new CSV file\n";
		echo "\nRun as the web server user, so that the files can be deleted.\n";
	}

	private function fail($message)
	{
		fwrite(STDERR, $message . "\n");
		exit(1);
	}
}
