<?php  if ( ! defined('BASEPATH')) exit('No direct script access allowed');

/**
 * Data file keys and links <-> DDI 2.5 file structure (fileDscr/fileTxt/fileStrc/recGrp).
 *
 * DDI 2.5: "recidvar indicates the variable that identifies the record group" and
 * "keyvar ... provides the link to other record types ... the keyvar on the person
 * record will indicate the household to which it belongs".
 *
 * Export, per data file that has key variables or takes part in a link:
 *   <fileStrc type="relational">
 *     <recGrp ID="RG_F2" recidvar="V10 V11" keyvar="V10"/>          (person)
 *     <recGrp ID="RG_F1" recidvar="V1" recGrp="RG_F2 RG_F3"/>       (household)
 *   </fileStrc>
 *   - recidvar: the file's own key (is_key = 1, in column order)
 *   - recGrp: record groups nested under this one. The parent is the "one" side of a
 *     link: the to file, or the from file for one_to_many.
 *   - keyvar: on the nested (child) file, its link columns, listed in the order of
 *     the parent's key, one group per parent, parents in natural file ID order. Only
 *     links that join to the parent's key are listed (DDI cannot name other parent
 *     columns); a column shared by two links is listed once per link.
 * DDI has no place for cardinality or notes. A link within one file is not written.
 *
 * Import:
 *   - When any record group has recidvar: recidvar gives each file's key; a nested
 *     file's keyvar is split into one group per parent (natural file ID order, as many
 *     columns as the parent's key) and paired with the parent's key by position. If the
 *     counts do not add up, columns are paired by name instead.
 *   - Otherwise (older files): keyvar naming variables of the same file is that file's
 *     key, and a nested file joins its parent's key by matching variable names.
 *   - Either way, keyvar naming variables of another file is a link from this file to
 *     that one, paired by name.
 * A link is imported only when every parent key column is paired (a join on part of the
 * key would match the wrong records); otherwise it is reported as a warning. Rebuilt
 * links are many_to_one, from the nested file to its parent.
 */
class Data_relationships_ddi
{
	const RECORD_GROUP_PREFIX = 'RG_';

	private $ci;

	public function __construct()
	{
		$this->ci =& get_instance();
		$this->ci->load->model('Editor_data_relationships_model');
		$this->ci->load->model('Editor_variable_model');
	}

	public static function record_group_id($file_id)
	{
		return self::RECORD_GROUP_PREFIX . $file_id;
	}

	/**
	 * Record group per data file for DDI export.
	 *
	 * @param int $sid
	 * @return array file_id => array('id' => recGrp ID, 'recidvar' => own key vids,
	 *               'keyvar' => link column vids, 'children' => recGrp IDs);
	 *               files with no key and no link are left out
	 */
	public function export_structures($sid)
	{
		$links = $this->ci->Editor_data_relationships_model->get_all_resolved($sid);

		$file_ids = array();
		$this->ci->db->select('file_id');
		$this->ci->db->where('sid', (int) $sid);
		$this->ci->db->order_by('file_id');
		foreach ($this->ci->db->get('editor_data_files')->result_array() as $row) {
			$file_ids[] = (string) $row['file_id'];
		}
		$keys = array();
		foreach ($file_ids as $file_id) {
			$keys[$file_id] = array_values($this->ci->Editor_variable_model->get_key_variable_names($sid, $file_id, true));
		}

		$children = array();
		$linked = array();
		$foreign = array();   // child => parent => child vids in parent key order
		foreach ($links as $link) {
			if ($link['from_file_id'] === $link['to_file_id']) {
				continue;
			}
			// The "one" side is the parent record group: the target file for
			// many_to_one and one_to_one, the source file for one_to_many.
			$one_to_many = isset($link['cardinality']) && $link['cardinality'] === 'one_to_many';
			$parent = $one_to_many ? $link['from_file_id'] : $link['to_file_id'];
			$child = $one_to_many ? $link['to_file_id'] : $link['from_file_id'];
			// Reverse links with clashing cardinalities would nest each file under the
			// other; keep the first nesting.
			if (isset($children[$child][self::record_group_id($parent)])) {
				continue;
			}
			$linked[$parent] = true;
			$linked[$child] = true;
			$children[$parent][self::record_group_id($child)] = true;

			// keyvar only for a link that joins to the parent's whole key, and one link per parent.
			$parent_key = isset($keys[$parent]) ? $keys[$parent] : array();
			if (!$parent_key || isset($foreign[$child][$parent])) {
				continue;
			}
			$by_parent_col = array();
			foreach ($link['columns'] as $pair) {
				$parent_col = $one_to_many ? $pair['from_vid'] : $pair['to_vid'];
				$by_parent_col[$parent_col] = $one_to_many ? $pair['to_vid'] : $pair['from_vid'];
			}
			$cols = array_keys($by_parent_col);
			sort($cols);
			$sorted_key = $parent_key;
			sort($sorted_key);
			if ($cols !== $sorted_key || count($by_parent_col) !== count($link['columns'])) {
				continue;
			}
			$foreign[$child][$parent] = array();
			foreach ($parent_key as $vid) {
				$foreign[$child][$parent][] = $by_parent_col[$vid];
			}
		}

		$out = array();
		foreach ($file_ids as $file_id) {
			if (!$keys[$file_id] && !isset($linked[$file_id])) {
				continue;
			}
			$keyvar = array();
			if (isset($foreign[$file_id])) {
				$parents = array_keys($foreign[$file_id]);
				usort($parents, 'strnatcmp');
				foreach ($parents as $parent) {
					$keyvar = array_merge($keyvar, $foreign[$file_id][$parent]);
				}
			}
			$out[$file_id] = array(
				'id' => self::record_group_id($file_id),
				'recidvar' => $keys[$file_id],
				'keyvar' => $keyvar,
				'children' => isset($children[$file_id]) ? array_keys($children[$file_id]) : array(),
			);
		}
		return $out;
	}

	/**
	 * Set file keys and create links from DDI file structures, after the DDI's data
	 * files and variables are imported.
	 *
	 * @param int $sid
	 * @param array $structures DDIReader::get_file_structures()
	 * @param array $doc_vid_uids "FID|UPPER(document vid)" => uid, from the variable import
	 * @return array{keys:int, links:int, warnings:string[]}
	 */
	public function import_structures($sid, array $structures, array $doc_vid_uids)
	{
		$result = array('keys' => 0, 'links' => 0, 'warnings' => array());
		if (!$structures) {
			return $result;
		}

		$vars = array();
		$by_name = array();
		$this->ci->db->select('uid, vid, fid, name');
		$this->ci->db->where('sid', (int) $sid);
		foreach ($this->ci->db->get('editor_variables')->result_array() as $row) {
			$vars[(int) $row['uid']] = $row;
			$by_name[(string) $row['fid']][strtolower((string) $row['name'])] = (int) $row['uid'];
		}

		// Document vid => every imported copy (a variable can be fanned out to several files).
		$doc_index = array();
		foreach ($doc_vid_uids as $key => $uid) {
			$pos = strpos($key, '|');
			if ($pos === false || !isset($vars[(int) $uid])) {
				continue;
			}
			$doc_index[substr($key, $pos + 1)][] = array('fid' => substr($key, 0, $pos), 'uid' => (int) $uid);
		}

		$rg_owner = array();
		$by_recidvar = false;
		foreach ($structures as $file_id => $strc) {
			foreach ($strc['record_groups'] as $rg) {
				if ($rg['id'] !== '') {
					$rg_owner[$rg['id']] = (string) $file_id;
				}
				if (!empty($rg['recidvar'])) {
					$by_recidvar = true;
				}
			}
		}

		// Document vid in a given imported file => uid.
		$resolve = function ($token, $file_id) use ($doc_vid_uids, $vars) {
			$key = $file_id . '|' . strtoupper($token);
			return isset($doc_vid_uids[$key]) && isset($vars[(int) $doc_vid_uids[$key]]) ? (int) $doc_vid_uids[$key] : null;
		};

		$own_keys = array();      // file => uid => true (ordered)
		$child_keyvar = array();  // file => list of uids, duplicates kept (recidvar form)
		$foreign = array();       // from => to => uid => true (keyvar naming another file)
		foreach ($structures as $file_id => $strc) {
			$file_id = (string) $file_id;
			if (!isset($by_name[$file_id])) {
				continue;
			}
			foreach ($strc['record_groups'] as $rg) {
				if ($by_recidvar) {
					foreach (isset($rg['recidvar']) ? $rg['recidvar'] : array() as $token) {
						$uid = $resolve($token, $file_id);
						if ($uid === null) {
							$result['warnings'][] = 'Data file ' . $file_id . ': key variable ' . $token . ' not found.';
							continue;
						}
						$own_keys[$file_id][$uid] = true;
					}
				}
				foreach ($rg['keyvar'] as $token) {
					$uid = $resolve($token, $file_id);
					if ($uid !== null) {
						if ($by_recidvar) {
							$child_keyvar[$file_id][] = $uid;
						} else {
							$own_keys[$file_id][$uid] = true;
						}
						continue;
					}
					$cands = isset($doc_index[strtoupper($token)]) ? $doc_index[strtoupper($token)] : array();
					if (!$cands) {
						$result['warnings'][] = 'Data file ' . $file_id . ': key variable ' . $token . ' not found.';
						continue;
					}
					$foreign[$file_id][$cands[0]['fid']][$cands[0]['uid']] = true;
				}
			}
		}

		foreach ($own_keys as $file_id => $uids) {
			foreach (array_keys($uids) as $uid) {
				$this->ci->Editor_variable_model->update_row($sid, $uid, array('is_key' => 1));
				$result['keys']++;
			}
		}

		$links = array();
		$add_columns = function ($from, $to, array $columns) use (&$links) {
			$links[$from . '>' . $to] = array(
				'from_file_id' => $from,
				'to_file_id' => $to,
				'cardinality' => Editor_data_relationships_model::DEFAULT_CARDINALITY,
				'columns' => $columns,
			);
		};
		// Pair each parent column with the same-named child column.
		$add_by_name = function ($from, $to, array $parent_uids, $source) use (&$links, &$result, $vars, $by_name, $add_columns) {
			if (isset($links[$from . '>' . $to])) {
				return;
			}
			$columns = array();
			$missing = array();
			foreach ($parent_uids as $uid) {
				$name = strtolower((string) $vars[$uid]['name']);
				if (isset($by_name[$from][$name])) {
					$columns[] = array('from_vid' => $vars[$by_name[$from][$name]]['vid'], 'to_vid' => $vars[$uid]['vid']);
				} else {
					$missing[] = $vars[$uid]['name'];
				}
			}
			// A join on part of the key would match the wrong records: all or nothing.
			if ($missing) {
				$result['warnings'][] = 'Link ' . $from . ' -> ' . $to . ' (' . $source . '): no variable named '
					. implode(', ', $missing) . ' in ' . $from . '; link not imported.';
				return;
			}
			if ($columns) {
				$add_columns($from, $to, $columns);
			}
		};

		foreach ($foreign as $from => $parents) {
			foreach ($parents as $to => $uids) {
				$add_by_name($from, $to, array_keys($uids), 'keyvar');
			}
		}

		// Nesting: each nested file links to every parent record group it sits under.
		$parents_of = array();
		foreach ($structures as $parent => $strc) {
			$parent = (string) $parent;
			foreach ($strc['record_groups'] as $rg) {
				foreach ($rg['children'] as $child_rg) {
					if (!isset($rg_owner[$child_rg])) {
						$result['warnings'][] = 'Data file ' . $parent . ': nested record group ' . $child_rg . ' not found.';
						continue;
					}
					if ($rg_owner[$child_rg] !== $parent) {
						$parents_of[$rg_owner[$child_rg]][$parent] = true;
					}
				}
			}
		}

		foreach ($parents_of as $child => $parent_set) {
			$parents = array_keys($parent_set);
			usort($parents, 'strnatcmp');
			$parent_keys = array();
			$needed = 0;
			foreach ($parents as $parent) {
				$parent_keys[$parent] = isset($own_keys[$parent]) ? array_keys($own_keys[$parent]) : array();
				$needed += count($parent_keys[$parent]);
			}
			// keyvar holds one group per parent, as many columns as the parent's key.
			$list = isset($child_keyvar[$child]) ? $child_keyvar[$child] : array();
			$by_position = $by_recidvar && $list && count($list) === $needed;
			$offset = 0;
			foreach ($parents as $parent) {
				$pk = $parent_keys[$parent];
				$start = $offset;
				$offset += count($pk);
				if (isset($links[$child . '>' . $parent])) {
					continue;
				}
				if (!$pk) {
					$result['warnings'][] = 'Link ' . $child . ' -> ' . $parent . ' (recGrp): ' . $parent
						. ' has no key variables to join on; link not imported.';
					continue;
				}
				if ($by_position) {
					$columns = array();
					foreach ($pk as $i => $parent_uid) {
						$columns[] = array('from_vid' => $vars[$list[$start + $i]]['vid'], 'to_vid' => $vars[$parent_uid]['vid']);
					}
					$add_columns($child, $parent, $columns);
				} else {
					$add_by_name($child, $parent, $pk, 'recGrp');
				}
			}
		}

		foreach ($links as $link) {
			try {
				$this->ci->Editor_data_relationships_model->save($sid, $link);
				$result['links']++;
			} catch (Exception $e) {
				$result['warnings'][] = 'Link ' . $link['from_file_id'] . ' -> ' . $link['to_file_id'] . ' not imported: ' . $e->getMessage();
			}
		}

		return $result;
	}
}
