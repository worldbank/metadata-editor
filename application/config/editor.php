<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/*
|--------------------------------------------------------------------------
| Configurations for Metadata editor
|--------------------------------------------------------------------------
|
|
*/

//Storage root folder for editor
$config['editor']['storage_path']=getenv('EDITOR_STORAGE_PATH') ? getenv('EDITOR_STORAGE_PATH') : 'datafiles/editor';

//Path for storing user-defined schemas
$config['editor']['user_schema_path']=rtrim($config['editor']['storage_path'],'/').'/user-schemas';

//Python fastapi server url; url must end with a slash [default - http://localhost:8000/]
$config['editor']['data_api_url']=getenv('EDITOR_DATA_API_URL') ? getenv('EDITOR_DATA_API_URL') : 'http://localhost:8000/';

//Path for core editor form templates (JSON, shipped with the application)
$config['editor']['core_template_path']=APPPATH.'editor_templates';

// Local overrides (gitignored). Copy from editor.local.php.example if needed.
if (is_file(__DIR__ . '/editor.local.php')) {
	include __DIR__ . '/editor.local.php';
}
