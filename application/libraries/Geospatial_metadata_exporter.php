<?php  if ( ! defined('BASEPATH')) exit('No direct script access allowed');

/**
 * Geospatial Metadata Exporter
 *
 * Writes the layers of a project as "geospatial-metadata" documents, the format of geometadatatools that
 * Geospatial_features_model::import_metadata_document() reads.
 *
 * What users entered is added per layer as "annotations". Not stored in the editor, so not in the documents: the
 * dates of the source file and the exact column types (int32 is exported as integer).
 */
class Geospatial_metadata_exporter
{
	/** Characteristic metadata entered by users; the rest was extracted from the file */
	private $user_fields = array('definition', 'code', 'cardinality', 'valueMeasurementUnit', 'listedValue');

	private $ci;

	function __construct()
	{
		$this->ci =& get_instance();
		$this->ci->load->model('Geospatial_features_model');
		$this->ci->load->model('Geospatial_feature_chars_model');
	}

	/**
	 * @param int $sid Project ID
	 * @param array|null $feature_ids Only these features; null for all
	 * @return array File name => JSON, one per source file. Features without a source file are left out.
	 * @throws Exception If there is nothing to export
	 */
	function export_files($sid, $feature_ids = null)
	{
		$groups = array();
		$totals = array();
		foreach ($this->ci->Geospatial_features_model->select_by_project($sid) as $feature) {
			if (trim((string)$feature['file_name']) === '') {
				continue;
			}
			$file_type = $feature['geometry_type'] === 'raster' || $feature['layer_type'] === 'raster' ? 'raster' : 'vector';
			$key = $feature['file_name'] . '|' . $file_type;
			$totals[$key] = ($totals[$key] ?? 0) + 1;
			if ($feature_ids === null || in_array((int)$feature['id'], $feature_ids, true)) {
				$groups[$key][] = $feature;
			}
		}
		if (empty($groups)) {
			throw new Exception('No features with a source file to export');
		}

		$files = array();
		$used = array();
		foreach ($groups as $key => $features) {
			usort($features, function ($a, $b) { return (int)$a['id'] - (int)$b['id']; });
			$source = $features[0]['file_name'];
			$base = pathinfo($source, PATHINFO_FILENAME);
			if (count($features) === 1 && $totals[$key] > 1) {
				$base .= '_' . $features[0]['layer_name']; // one of several layers
			}
			$base = $this->safe_file_name($base);

			$name = $base . '.metadata.json';
			// roads.shp and roads.gpkg
			for ($i = 1; isset($used[strtolower($name)]); $i++) {
				$name = $this->safe_file_name($source) . ($i > 1 ? '_' . $i : '') . '.metadata.json';
			}
			$used[strtolower($name)] = true;

			$document = $this->build_document($features, substr($key, -6) === 'raster');
			$json = json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
			if ($json === false) {
				throw new Exception('Failed to export ' . $source . ': ' . json_last_error_msg());
			}
			$files[$name] = $json;
		}
		return $files;
	}

	private function safe_file_name($name)
	{
		return str_replace(array('/', '\\', ':', '*', '?', '"', '<', '>', '|'), '_', $name);
	}

	private function build_document($features, $is_raster)
	{
		$first = $features[0];
		$bytes = (int)$first['file_size'];
		$extension = pathinfo($first['file_name'], PATHINFO_EXTENSION);

		$document = array(
			'format' => 'geospatial-metadata',
			'version' => 1,
			'file_type' => $is_raster ? 'raster' : 'vector',
			'file_info' => array(
				'file_size' => $this->format_size($bytes),
				'file_name' => $first['file_name'],
				'file_extension' => $extension === '' ? '' : '.' . $extension
			),
			'bounding_box' => $this->build_bounding_box($features)
		);
		if ($is_raster) {
			$document['raster_stats'] = $first['metadata']['raster_stats'] ?? null;
		}

		$document['layers'] = array();
		foreach ($features as $feature) {
			$document['layers'][] = $this->build_layer($feature, $is_raster);
		}
		return $document;
	}

	private function build_layer($feature, $is_raster)
	{
		$metadata = is_array($feature['metadata']) ? $feature['metadata'] : array();
		$characteristics = $this->ci->Geospatial_feature_chars_model->select_by_feature_id($feature['id']);

		$layer_name = (string)$feature['layer_name'];
		if ($layer_name === '') {
			$layer_name = $is_raster ? '1' : $feature['name'];
		}
		$layer = array('layer_name_or_band_index' => $is_raster && ctype_digit($layer_name) ? (int)$layer_name : $layer_name);
		foreach (array('projection', 'crs') as $key) {
			if (isset($metadata[$key])) {
				$layer[$key] = $metadata[$key];
			}
		}

		if ($is_raster) {
			$band = array();
			foreach ($characteristics as $characteristic) {
				if (isset($characteristic['metadata']['band_index'])) {
					$band = $this->build_statistics($characteristic);
					break;
				}
			}
			$layer['analytics'] = array('feature_statistics' => (object)$band);
		} else {
			$layer_info = isset($metadata['layer_info']) && is_array($metadata['layer_info']) ? $metadata['layer_info'] : array();
			$layer_info += array('rows' => (int)$feature['feature_count']);
			if (!empty($feature['bounds'])) {
				$layer_info += array('geographicBoundingBox' => $feature['bounds']);
			}

			$types = array();
			$statistics = array();
			foreach ($characteristics as $characteristic) {
				$types[$characteristic['name']] = $characteristic['data_type'] ?: 'string';
				$field = $this->build_statistics($characteristic);
				if (!empty($field)) {
					$statistics[$characteristic['name']] = $field;
				}
			}
			$layer['analytics'] = array(
				'layer' => $layer_info,
				'feature_types' => (object)$types,
				'feature_statistics' => (object)$statistics
			);
		}

		$layer['annotations'] = $this->build_annotations($feature, $characteristics);
		return $layer;
	}

	/**
	 * The extracted part of the metadata of a characteristic.
	 */
	private function build_statistics($characteristic)
	{
		$metadata = is_array($characteristic['metadata']) ? $characteristic['metadata'] : array();
		$statistics = array_diff_key($metadata, array_flip($this->user_fields));

		// The import turns the distinct values into listed values
		if (isset($statistics['number_of_categories']) && !isset($statistics['data_dictionary'])
			&& !empty($metadata['listedValue']) && is_array($metadata['listedValue'])) {
			$statistics['data_dictionary'] = array();
			foreach ($metadata['listedValue'] as $value) {
				$code = $value['code'] ?? '';
				$is_integer = $characteristic['data_type'] === 'integer' && (string)(int)$code === (string)$code;
				$statistics['data_dictionary'][] = $is_integer ? (int)$code : $code;
			}
		}

		// Without the cast, empty objects and objects with the keys 0, 1, 2... are written as lists
		foreach (array('frequencies', 'summary_statistics', 'metadata') as $key) {
			if (isset($statistics[$key]) && is_array($statistics[$key])) {
				$statistics[$key] = (object)$statistics[$key];
			}
		}
		return $statistics;
	}

	private function build_annotations($feature, $characteristics)
	{
		$aliases = $feature['aliases'];
		if (is_string($aliases)) {
			$aliases = json_decode($aliases, true);
		}

		$fields = array();
		foreach ($characteristics as $characteristic) {
			$metadata = is_array($characteristic['metadata']) ? $characteristic['metadata'] : array();
			$field = array('label' => $characteristic['label']);
			foreach ($this->user_fields as $key) {
				$field[$key] = $metadata[$key] ?? null;
			}
			$field = array_filter($field, function ($value) { return $value !== null && $value !== '' && $value !== array(); });
			if (!empty($field)) {
				$fields[$characteristic['name']] = $field;
			}
		}

		return array(
			'name' => $feature['name'],
			'code' => $feature['code'],
			'definition' => $feature['definition'],
			'is_abstract' => (bool)$feature['is_abstract'],
			'aliases' => is_array($aliases) ? $aliases : array(),
			'fields' => (object)$fields
		);
	}

	/**
	 * Extent of the source file. Null if layers have no extent, or if one of several layers crosses the 180° meridian.
	 */
	private function build_bounding_box($features)
	{
		$keys = array('westBoundLongitude' => 'min', 'eastBoundLongitude' => 'max', 'southBoundLatitude' => 'min', 'northBoundLatitude' => 'max');
		$boxes = array();
		foreach ($features as $feature) {
			$box = $feature['bounds'];
			if (!is_array($box) || array_diff_key($keys, array_filter($box, 'is_numeric'))) {
				continue;
			}
			$boxes[] = array_intersect_key($box, $keys);
		}
		if (empty($boxes)) {
			return null;
		}

		$extent = $boxes[0];
		foreach ($boxes as $box) {
			if (count($boxes) > 1 && $box['westBoundLongitude'] > $box['eastBoundLongitude']) {
				return null;
			}
			foreach ($keys as $key => $function) {
				$extent[$key] = $function($extent[$key], $box[$key]);
			}
		}

		$bounding_box = array('geographicBoundingBox' => $extent);
		$geohash = $features[0]['metadata']['layer_info']['geohash'] ?? null;
		if ($geohash !== null && $extent == array_intersect_key((array)$features[0]['bounds'], $keys)) {
			$bounding_box['geohash'] = $geohash;
		}
		return $bounding_box;
	}

	private function format_size($bytes)
	{
		$size = $bytes;
		$units = array('B', 'KB', 'MB', 'GB', 'TB');
		for ($i = 0; $size >= 1024 && $i < count($units) - 1; $i++) {
			$size /= 1024;
		}
		return array('size' => $size, 'unit' => $units[$i], 'bytes' => $bytes);
	}
}
