<?php  if ( ! defined('BASEPATH')) exit('No direct script access allowed');

/*
|--------------------------------------------------------------------------
| Configurations values to store in the DB
|--------------------------------------------------------------------------
|
| This file lists all the required configuration settings that must be stored 
| in the database. If a setting is not in the DB, it will be created automatically if 
| included in this file
|
*/

$config['catalog_root']='datafiles';
$config['ddi_import_folder']='imports';

//default cache expiration in seconds
$config['cache_default_expires'] = 60*60*2;//2 hours

//To disable cache set value to 1
$config['cache_disabled'] = 1;

//site's default language
$config['language'] = 'english';

//enabled languages (JSON array)
$config['supported_languages'] = json_encode(array(
    array('folder' => 'english', 'code' => 'en', 'display' => 'English',  'direction' => 'ltr'),
    array('folder' => 'french',  'code' => 'fr', 'display' => 'Français', 'direction' => 'ltr'),
    array('folder' => 'spanish', 'code' => 'es', 'display' => 'Español',  'direction' => 'ltr'),
    array('folder' => 'portuguese', 'code' => 'pt', 'display' => 'Português', 'direction' => 'ltr'),
    array('folder' => 'uzbek',   'code' => 'uz', 'display' => 'Uzbek',    'direction' => 'ltr'),
));

// Default roles for newly registered / activated users (JSON array of role names)
$config['default_user_roles'] = json_encode(array('User', 'Editor'));

// Allow project owners to share projects with other users ('1' = enabled, '0' = disabled)
$config['project_sharing'] = '1';

// Metadata assessment (Issues → Assess metadata); requires FastAPI review routes and background worker ('1' = enabled, '0' = disabled)
$config['metadata_assessment_enabled'] = '0';

// Site-wide monthly limit for metadata assessments (0 = unlimited, no limit enforced)
$config['metadata_assessment_monthly_limit'] = '200';

// Frequency distributions are computed per distinct value, so a high-cardinality variable
// can produce a very large list. A list is never truncated — a partial distribution reads
// as a real one and is worse than none — so these limits decide whether it is computed at
// all. Variables skipped here still report distinct_value_count and labelled_value_count.
// (0 = unlimited)

// Above this many distinct values, frequencies are not computed unless the user asks for
// them on the variable (Statistics → Frequencies).
$config['variable_frequency_auto_limit'] = '5000';

// Above this many distinct values, frequencies are refused even when explicitly requested.
// A category row costs ~95-161 bytes of DDI XML, so this is also what bounds one
// variable's contribution to published metadata: roughly 1-1.6 MB at the default.
$config['variable_frequency_max_limit'] = '10000';

// Enabled project schema UIDs for create/import UI (JSON array; empty = all schemas enabled)
$config['enabled_project_schemas'] = '';

// Site feature toggles ('1' = enabled, '0' = disabled; UI hiding only in this phase)
$config['issues_enabled'] = '1';
$config['data_structures_enabled'] = '1';
$config['schemas_enabled'] = '1';
$config['tags_enabled'] = '1';

// In-app notification retention (days). Inbox and prune cron hide/delete older rows.
$config['notifications_retention_days'] = '30';

/* End of file config.php */
/* Location: ./system/application/config/config.php */