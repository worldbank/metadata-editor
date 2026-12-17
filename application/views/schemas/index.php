<!DOCTYPE html>
<html>

<head>
  <link rel="icon" href="<?php echo base_url();?>favicon.ico">
  <link href="https://fonts.googleapis.com/css?family=Roboto:100,300,400,500,700,900" rel="stylesheet">
  <link href="<?php echo base_url();?>vue-app/assets/mdi.min.css" rel="stylesheet">
  <link href="<?php echo base_url();?>vue-app/assets/vuetify.min.css" rel="stylesheet">
  <link href="<?php echo base_url();?>vue-app/assets/bootstrap.min.css" rel="stylesheet">

  <script src="<?php echo base_url();?>vue-app/assets/jquery.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/bootstrap.bundle.min.js"></script>
  <link href="<?php echo base_url();?>vue-app/assets/styles.css?v=<?php echo @filemtime(FCPATH.'vue-app/assets/styles.css');?>" rel="stylesheet">
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, minimal-ui">

<?php
  $user=$this->session->userdata('username');
  $this->load->library('Editor_acl');
  
  $user_info=array_merge(array(
    'username'=> $user,
    'is_logged_in'=> !empty($user),
    'is_admin'=> $this->ion_auth->is_admin(),
    'can_access_site_admin'=> $this->ion_auth->can_access_site_admin(),
    'can_access_admin_dashboard'=> $this->ion_auth->can_access_admin_dashboard(),
  ), registry_acl_user_info_flags());
?>

</head>

<body class="layout-top-nav">

  <script>
    var CI = {
      'site_url': '<?php echo site_url(); ?>',
      'base_url': '<?php echo base_url(); ?>',
      'user_info': <?php echo json_encode($user_info); ?>
    };
  </script>

  <script type="text/x-template" id="schema-mapping-template">
    <div class="container-fluid projects-page schemas-page schemas-form-page">
      <router-link class="members-back" :to="backRoute"><v-icon small>mdi-arrow-left</v-icon>{{$t('back_to_schema')}}</router-link>

      <div class="projects-head">
        <h1 class="projects-title">
          {{$t('core_field_mappings')}}
          <span v-if="schemaTitle" class="members-collection" dir="auto">{{ schemaTitle }}</span>
        </h1>
      </div>

      <div v-if="loading" class="page-card page-empty-state">
        <v-progress-circular indeterminate color="primary"></v-progress-circular>
      </div>

      <template v-else>
        <v-card class="page-card schemas-section">
          <div class="page-card-head">
            <div>
              <h2 class="page-card-title">{{$t('core_fields')}}</h2>
              <div class="page-card-sub">{{ isCore ? $t('core_mappings_builtin_hint') : $t('core_field_mappings_hint') }}</div>
            </div>
          </div>
          <div class="projects-table-wrap">
            <table class="table page-table schemas-map-table">
              <thead>
                <tr>
                  <th class="schemas-map-col-core">{{$t('core_field')}}</th>
                  <th>{{$t('mapped_field')}}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="field in coreFields" :key="field.key">
                  <td class="schemas-map-col-core">
                    <div class="schemas-map-label">{{ $t(field.label) }} <span v-if="field.required && !coreFieldsLocked" class="schemas-required">*</span></div>
                    <div class="schemas-map-key">{{ field.key }}</div>
                  </td>
                  <td v-if="coreFieldsLocked" class="schemas-map-paths">
                    <div v-if="!lockedPaths(field.key).length" class="schemas-empty">{{$t('not_mapped')}}</div>
                    <div v-for="(item, i) in lockedPaths(field.key)" :key="i" class="schemas-map-path">
                      <code class="schemas-code">{{ item.path }}</code>
                      <span v-if="item.source === 'builtin'" class="templates-kind" :title="$t('built_in_help')">{{$t('built_in')}}</span>
                    </div>
                    <div v-if="field.rule && lockedPaths(field.key).length" class="schemas-map-rule">{{ $t(field.rule) }}</div>
                  </td>
                  <td v-else>
                    <v-autocomplete
                      v-model="form.core_fields[field.key]"
                      :items="fieldOptions"
                      :loading="fieldsLoading"
                      :placeholder="$t('select_schema_fields')"
                      class="schemas-mono"
                      multiple
                      small-chips
                      deletable-chips
                      outlined
                      dense
                      hide-details
                      persistent-placeholder
                    ></v-autocomplete>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <div class="schemas-section-body schemas-map-note">{{$t('core_field_order_hint')}}</div>
        </v-card>

        <v-card class="page-card schemas-section">
          <div class="page-card-head">
            <div>
              <h2 class="page-card-title">
                {{$t('attributes')}}
                <span v-if="attributes.length + builtinAttributes.length" class="page-group-count">{{ attributes.length + builtinAttributes.length }}</span>
              </h2>
              <div class="page-card-sub">{{ isCore && canEdit ? $t('core_attributes_hint') : $t('attributes_hint') }}</div>
            </div>
            <div v-if="canEdit" class="page-card-actions">
              <v-btn class="page-btn" outlined small @click="addAttribute"><v-icon small left>mdi-plus</v-icon>{{$t('add_attribute')}}</v-btn>
            </div>
          </div>
          <div v-if="!attributes.length && !builtinAttributes.length" class="schemas-section-body schemas-empty">{{$t('no_attributes')}}</div>
          <div v-else class="projects-table-wrap">
            <table class="table page-table schemas-map-table">
              <thead>
                <tr>
                  <th class="schemas-map-col-core">{{$t('attribute_key')}}</th>
                  <th>{{$t('mapped_field')}}</th>
                  <th v-if="canEdit" class="projects-col-actions"></th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="item in builtinAttributes" :key="'builtin-' + item.key">
                  <td class="schemas-map-col-core">
                    <div class="schemas-map-label schemas-mono">{{ item.key }}</div>
                  </td>
                  <td class="schemas-map-paths">
                    <div v-for="(path, i) in item.paths" :key="i" class="schemas-map-path">
                      <code class="schemas-code">{{ path }}</code>
                      <span class="templates-kind" :title="$t('built_in_help')">{{$t('built_in')}}</span>
                    </div>
                  </td>
                  <td v-if="canEdit" class="projects-col-actions"></td>
                </tr>
                <template v-if="!canEdit">
                  <tr v-for="row in attributes" :key="row.id">
                    <td class="schemas-map-col-core">
                      <div class="schemas-map-label schemas-mono">{{ row.key }}</div>
                    </td>
                    <td class="schemas-map-paths">
                      <div class="schemas-map-path"><code class="schemas-code">{{ row.field }}</code></div>
                    </td>
                  </tr>
                </template>
                <template v-else>
                <tr v-for="(row, index) in attributes" :key="row.id">
                  <td class="schemas-map-col-core">
                    <v-text-field
                      v-model="row.key"
                      class="schemas-mono"
                      :error="!!attributeError(row, index)"
                      :placeholder="$t('attribute_key')"
                      outlined
                      dense
                      hide-details
                    ></v-text-field>
                    <div v-if="attributeError(row, index)" class="schemas-message is-error">{{ attributeError(row, index) }}</div>
                  </td>
                  <td>
                    <v-autocomplete
                      v-model="row.field"
                      :items="fieldOptions"
                      :loading="fieldsLoading"
                      :placeholder="$t('select_schema_field')"
                      class="schemas-mono"
                      clearable
                      outlined
                      dense
                      hide-details
                      persistent-placeholder
                    ></v-autocomplete>
                  </td>
                  <td class="projects-col-actions">
                    <v-btn icon small :title="$t('remove')" :aria-label="$t('remove') + ': ' + (row.key || '')" @click="removeAttribute(index)"><v-icon small>mdi-close</v-icon></v-btn>
                  </td>
                </tr>
                </template>
              </tbody>
            </table>
          </div>
        </v-card>

        <div v-if="formErrorMessage" class="schemas-note is-error">
          <v-icon small>mdi-alert-circle-outline</v-icon>
          <div>{{ formErrorMessage }}</div>
        </div>

        <div class="schemas-actions">
          <template v-if="canEdit">
            <v-btn class="page-btn" outlined small :disabled="saving" @click="cancel">{{$t('cancel')}}</v-btn>
            <v-btn class="page-btn page-btn-primary" color="primary" depressed small :loading="saving" @click="submit">{{$t('save_mappings')}}</v-btn>
          </template>
          <v-btn v-else class="page-btn" outlined small @click="cancel">{{$t('back_to_schema')}}</v-btn>
        </div>
      </template>
    </div>
  </script>

  <div id="app" data-app>
    <div class="wrapper">
      <v-app>
        <vue-global-site-header></vue-global-site-header>
        <global-sidebar active="schemas"></global-sidebar>
        <alert-dialog></alert-dialog>
        <confirm-dialog></confirm-dialog>
        <page-confirm-dialog></page-confirm-dialog>
        <v-toast></v-toast>
        <router-view v-cloak></router-view>
      </v-app>
    </div>
  </div>

  <script type="text/x-template" id="schema-detail-template">
    <div class="container-fluid projects-page schemas-page schemas-detail-page">
      <router-link class="members-back" :to="{ name: 'schemas-list' }"><v-icon small>mdi-arrow-left</v-icon>{{$t('back_to_schemas')}}</router-link>

      <div v-if="loading" class="page-card page-empty-state">
        <v-progress-circular indeterminate color="primary"></v-progress-circular>
      </div>

      <div v-else-if="load_error" class="page-card page-empty-state">
        <v-icon size="40">mdi-alert-circle-outline</v-icon>
        <div>{{ load_error }}</div>
        <v-btn class="page-btn" small outlined @click="load">{{$t('retry')}}</v-btn>
      </div>

      <template v-else-if="schema">
        <div class="schemas-detail-head">
          <div class="projects-thumb schemas-thumb schemas-detail-icon" aria-hidden="true">
            <img v-if="iconSrc(schema)" :src="iconSrc(schema)" alt="" class="projects-thumb-icon">
            <span v-else>{{ (schema.title || schema.uid || '?').charAt(0).toUpperCase() }}</span>
          </div>
          <div class="schemas-detail-heading">
            <div class="templates-name-row">
              <h1 class="projects-title" dir="auto">{{ schema.title || schema.uid }}</h1>
              <span class="templates-kind" :class="isCoreSchema(schema) ? '' : 'is-custom'">
                <v-icon v-if="isCoreSchema(schema)" x-small>mdi-lock-outline</v-icon>{{ isCoreSchema(schema) ? $t('kind_core') : $t('kind_custom') }}
              </span>
              <span v-if="schema.status === 'draft'" class="templates-badge is-draft" :title="$t('schema_draft_help')">{{$t('draft')}}</span>
              <span v-else-if="schema.status === 'deprecated'" class="templates-badge is-draft">{{$t('schema_status_deprecated')}}</span>
            </div>
            <div class="templates-uid">
              {{ schema.uid }}<span v-if="schema.alias && schema.alias !== schema.uid" :title="$t('schema_alias_help')"> · {{ schema.alias }}</span><span v-if="schema.agency"> · {{ schema.agency }}</span>
            </div>
          </div>
          <div class="schemas-detail-actions">
            <v-btn class="page-btn" outlined small @click="previewSchema(schema)"><v-icon small left>mdi-book-open-outline</v-icon>{{$t('schema_documentation')}}</v-btn>
            <v-menu offset-y left>
              <template v-slot:activator="{ on, attrs }">
                <v-btn class="page-btn" outlined small v-bind="attrs" v-on="on" :title="$t('more_options')" :aria-label="$t('more_options')"><v-icon small>mdi-dots-horizontal</v-icon></v-btn>
              </template>
              <schema-menu-items :item="schema" :show-documentation="false" @changed="load" @deleted="afterDelete"></schema-menu-items>
            </v-menu>
          </div>
        </div>

        <div class="projects-tabs schemas-detail-tabs" role="group" :aria-label="schema.title || schema.uid">
          <button v-for="item in tabs" :key="item.kind" type="button" class="projects-tab"
            :class="{'is-on': tab === item.kind}" :aria-pressed="String(tab === item.kind)" @click="openTab(item.kind)">
            {{ item.label }}<span v-if="item.count !== null" class="members-count">{{ item.count.toLocaleString() }}</span>
          </button>
        </div>

        <div class="schemas-detail-grid">
          <div class="schemas-detail-main">

            <template v-if="tab === 'overview'">
              <p v-if="schema.description" class="schemas-detail-text" dir="auto">{{ schema.description }}</p>

              <v-card class="page-card schemas-section">
                <div class="page-card-head">
                  <div>
                    <h2 class="page-card-title">{{$t('project_columns')}}</h2>
                    <div class="page-card-sub">{{$t('project_columns_hint')}}</div>
                  </div>
                  <div class="page-card-actions">
                    <v-btn class="page-btn" outlined small @click="editSchemaMappings(schema)"><v-icon small left>mdi-source-fork</v-icon>{{ mappingsLabel }}</v-btn>
                  </div>
                </div>
                <div class="projects-table-wrap">
                  <table class="table page-table schemas-map-table">
                    <thead>
                      <tr>
                        <th class="schemas-map-col-core">{{$t('core_field')}}</th>
                        <th>{{$t('mapped_field')}}</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr v-for="field in coreFields" :key="field.key">
                        <td class="schemas-map-col-core">
                          <div class="schemas-map-label">{{ $t(field.label) }}</div>
                          <div class="schemas-map-key">{{ field.key }}</div>
                        </td>
                        <td class="schemas-map-paths">
                          <div v-if="!lockedPaths(field.key).length" class="schemas-empty">{{$t('not_mapped')}}</div>
                          <div v-for="(item, i) in lockedPaths(field.key)" :key="i" class="schemas-map-path">
                            <code class="schemas-code">{{ item.path }}</code>
                            <span v-if="item.source === 'builtin'" class="templates-kind" :title="$t('built_in_help')">{{$t('built_in')}}</span>
                          </div>
                          <div v-if="field.rule && lockedPaths(field.key).length" class="schemas-map-rule">{{ $t(field.rule) }}</div>
                        </td>
                      </tr>
                      <tr v-for="item in mappedAttributes" :key="'attr-' + item.key">
                        <td class="schemas-map-col-core">
                          <div class="schemas-map-label schemas-mono">{{ item.key }}</div>
                          <div class="schemas-map-key">{{$t('attributes')}}</div>
                        </td>
                        <td class="schemas-map-paths">
                          <div v-for="(path, i) in item.paths" :key="i" class="schemas-map-path">
                            <code class="schemas-code">{{ path }}</code>
                            <span v-if="item.source === 'builtin'" class="templates-kind" :title="$t('built_in_help')">{{$t('built_in')}}</span>
                          </div>
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </v-card>
            </template>

            <v-card v-else-if="tab === 'files'" class="page-card schemas-section">
              <div class="page-card-head">
                <div>
                  <h2 class="page-card-title">{{$t('schema_files_label')}}</h2>
                  <div class="page-card-sub">{{$t('schema_files_hint')}}</div>
                </div>
                <div v-if="files.length > 1" class="page-card-actions">
                  <v-btn class="page-btn" outlined small :href="downloadAllUrl"><v-icon small left>mdi-folder-zip-outline</v-icon>{{$t('download_all')}}</v-btn>
                </div>
              </div>
              <div v-if="files_loading" class="page-empty-state">
                <v-progress-circular indeterminate color="primary" size="24"></v-progress-circular>
              </div>
              <div v-else-if="files_error" class="schemas-section-body schemas-empty">{{ files_error }}</div>
              <div v-else-if="!files.length" class="schemas-section-body schemas-empty">{{$t('no_main_schema_file')}}</div>
              <div v-else class="projects-table-wrap">
                <table class="table page-table schemas-files-table">
                  <thead>
                    <tr>
                      <th>{{$t('file')}}</th>
                      <th class="schemas-col-size">{{$t('size')}}</th>
                      <th class="projects-col-actions"></th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="file in files" :key="file.filename">
                      <td>
                        <div class="schemas-map-path">
                          <v-icon small>mdi-code-json</v-icon>
                          <span class="schemas-mono schemas-file-title">{{ file.filename }}</span>
                          <span v-if="file.is_main" class="templates-badge is-default">{{$t('main_file')}}</span>
                        </div>
                        <div v-if="!file.is_main" class="schemas-file-role">{{$t('referenced_file')}}</div>
                      </td>
                      <td class="schemas-col-size">{{ formatBytes(file.size) }}</td>
                      <td class="projects-col-actions">
                        <v-btn v-if="file.download_url" icon small :href="file.download_url" target="_blank" :title="$t('download')" :aria-label="$t('download') + ': ' + file.filename"><v-icon small>mdi-download-outline</v-icon></v-btn>
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </v-card>

            <v-card v-else-if="tab === 'templates'" class="page-card schemas-section">
              <div class="page-card-head">
                <div>
                  <h2 class="page-card-title">{{$t('templates')}}</h2>
                  <div class="page-card-sub">{{$t('schema_templates_hint')}}</div>
                </div>
              </div>
              <div v-if="templates_loading" class="page-empty-state">
                <v-progress-circular indeterminate color="primary" size="24"></v-progress-circular>
              </div>
              <div v-else-if="templates_error" class="schemas-section-body schemas-empty">{{ templates_error }}</div>
              <div v-else-if="!schemaTemplates.length" class="schemas-section-body schemas-empty">{{$t('no_schema_templates')}}</div>
              <div v-else class="projects-table-wrap">
                <table class="table page-table schemas-templates-table">
                  <thead>
                    <tr>
                      <th>{{$t('template')}}</th>
                      <th class="templates-col-kind">{{$t('schema_kind')}}</th>
                      <th class="templates-col-lang">{{$t('language')}}</th>
                      <th class="schemas-col-count">{{$t('schema_projects_count')}}</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="item in schemaTemplates" :key="item.uid">
                      <td>
                        <div class="templates-name-row">
                          <a class="projects-item-title" :href="templateUrl(item)" target="_blank" dir="auto">{{ item.name || item.uid }}</a>
                          <span v-if="item.default" class="templates-badge is-default"><v-icon x-small>mdi-check</v-icon>{{$t('default')}}</span>
                        </div>
                        <div v-if="item.description" class="templates-description" dir="auto" :title="item.description">{{ item.description }}</div>
                      </td>
                      <td class="templates-col-kind">
                        <span class="templates-kind" :class="'is-' + templateKind(item)">
                          <v-icon v-if="templateKind(item) !== 'custom'" x-small>mdi-lock-outline</v-icon>{{ $t('kind_' + templateKind(item)) }}
                        </span>
                      </td>
                      <td class="templates-col-lang"><span class="templates-lang">{{ item.lang }}</span></td>
                      <td class="schemas-col-count">{{ (item.project_count || 0).toLocaleString() }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </v-card>
          </div>

          <v-card tag="aside" class="page-card schemas-detail-side">
            <div class="schemas-side-section">
              <div class="schemas-side-title">{{$t('schema_used_by_heading')}}</div>
              <dl class="schemas-facts">
                <dt>{{$t('schema_projects_count')}}</dt>
                <dd>{{ (schema.project_count || 0).toLocaleString() }}</dd>
                <template v-if="!templates_error">
                  <dt>{{$t('schema_templates_count')}}</dt>
                  <dd><a href="#" @click.prevent="openTab('templates')">{{ schemaTemplates.length.toLocaleString() }}</a></dd>
                  <dt>{{$t('default_template')}}</dt>
                  <dd>
                    <a v-if="defaultTemplate" :href="templateUrl(defaultTemplate)" target="_blank" dir="auto">{{ defaultTemplate.name }}</a>
                    <span v-else class="projects-not-shared">–</span>
                  </dd>
                </template>
              </dl>
            </div>
            <div class="schemas-side-section">
              <div class="schemas-side-title">{{$t('schema')}}</div>
              <dl class="schemas-facts">
                <dt>{{$t('schema_uid')}}</dt>
                <dd class="schemas-mono">{{ schema.uid }}</dd>
                <template v-if="schema.alias && schema.alias !== schema.uid">
                  <dt>{{$t('alias')}}</dt>
                  <dd class="schemas-mono">{{ schema.alias }}</dd>
                </template>
                <dt>{{$t('agency')}}</dt>
                <dd>{{ schema.agency || '–' }}</dd>
                <dt>{{$t('schema_files_label')}}</dt>
                <dd><a href="#" @click.prevent="openTab('files')">{{ fileCount.toLocaleString() }}</a></dd>
                <template v-if="schema.updated">
                  <dt>{{$t('updated')}}</dt>
                  <dd>{{ dateLabel(schema.updated) }}</dd>
                </template>
              </dl>
            </div>
          </v-card>
        </div>
      </template>
    </div>
  </script>

  <script type="text/x-template" id="schema-menu-items-template">
    <v-list dense class="datafiles-menu">
      <v-list-item v-if="showDocumentation" @click="previewSchema(item)">
        <v-list-item-icon><v-icon small>mdi-book-open-outline</v-icon></v-list-item-icon>
        <v-list-item-title>{{$t('schema_documentation')}}</v-list-item-title>
      </v-list-item>
      <v-list-item @click="openApi(item, 'json')">
        <v-list-item-icon><v-icon small>mdi-code-json</v-icon></v-list-item-icon>
        <v-list-item-title>{{$t('openapi_json')}}</v-list-item-title>
      </v-list-item>
      <v-list-item @click="openApi(item, 'yaml')">
        <v-list-item-icon><v-icon small>mdi-code-braces</v-icon></v-list-item-icon>
        <v-list-item-title>{{$t('openapi_yaml')}}</v-list-item-title>
      </v-list-item>
      <v-list-item @click="compiledSchema(item)">
        <v-list-item-icon><v-icon small>mdi-download-outline</v-icon></v-list-item-icon>
        <v-list-item-title>{{$t('compiled_schema')}}</v-list-item-title>
      </v-list-item>

      <template v-if="!isEditable(item)">
        <v-divider class="my-1"></v-divider>
        <v-list-item @click="editSchemaMappings(item)">
          <v-list-item-icon><v-icon small>mdi-source-fork</v-icon></v-list-item-icon>
          <v-list-item-title>{{ isAdmin ? $t('core_field_mappings') : $t('view_mappings') }}</v-list-item-title>
        </v-list-item>
      </template>

      <template v-if="isEditable(item)">
        <v-divider class="my-1"></v-divider>
        <v-list-item @click="editSchema(item)">
          <v-list-item-icon><v-icon small>mdi-pencil-outline</v-icon></v-list-item-icon>
          <v-list-item-title>{{$t('edit')}}</v-list-item-title>
        </v-list-item>
        <v-list-item @click="editSchemaMappings(item)">
          <v-list-item-icon><v-icon small>mdi-source-fork</v-icon></v-list-item-icon>
          <v-list-item-title>{{$t('edit_core_mappings')}}</v-list-item-title>
        </v-list-item>
        <v-list-item @click="onRegenerate">
          <v-list-item-icon><v-icon small>mdi-refresh</v-icon></v-list-item-icon>
          <v-list-item-title>{{$t('regenerate_template')}}</v-list-item-title>
        </v-list-item>
        <v-divider class="my-1"></v-divider>
        <v-list-item class="datafiles-menu-danger" @click="onDelete">
          <v-list-item-icon><v-icon small>mdi-delete-outline</v-icon></v-list-item-icon>
          <v-list-item-title>{{$t('delete')}}</v-list-item-title>
        </v-list-item>
      </template>
    </v-list>
  </script>

  <script type="text/x-template" id="schema-list-template">
    <div class="container-fluid projects-page schemas-page">

      <div class="projects-head">
        <h1 class="projects-title">{{$t('schemas')}}</h1>
        <v-btn v-if="isAdmin" class="page-btn" small outlined @click="$router.push({ name: 'create-schema' })">
          <v-icon small left>mdi-upload</v-icon>{{$t('add_custom_schema')}}
        </v-btn>
      </div>

      <div v-if="loading" class="page-card page-empty-state">
        <v-progress-circular indeterminate color="primary"></v-progress-circular>
      </div>

      <div v-else-if="load_error" class="page-card page-empty-state">
        <v-icon size="40">mdi-alert-circle-outline</v-icon>
        <div>{{ load_error }}</div>
        <v-btn class="page-btn" small outlined @click="loadSchemas">{{$t('retry')}}</v-btn>
      </div>

      <template v-else>
        <v-card v-for="group in groups" :key="group.kind" class="page-card projects-card schemas-group">
          <div class="page-card-head">
            <div>
              <h2 class="page-card-title">
                {{ group.title }}
                <span v-if="group.items.length" class="page-group-count">{{ group.items.length }}</span>
              </h2>
              <div class="page-card-sub">{{ group.caption }}</div>
            </div>
          </div>

          <div v-if="!group.items.length" class="page-empty-state">
            <v-icon size="40">mdi-code-json</v-icon>
            <div>{{$t('no_custom_schemas')}}</div>
            <v-btn v-if="isAdmin" class="page-btn" small outlined @click="$router.push({ name: 'create-schema' })">
              <v-icon small left>mdi-upload</v-icon>{{$t('add_custom_schema')}}
            </v-btn>
          </div>

          <div v-else class="projects-table-wrap">
            <table class="table page-table projects-table schemas-table">
              <thead>
                <tr>
                  <th>{{$t('schema')}}</th>
                  <th class="schemas-col-agency">{{$t('agency')}}</th>
                  <th class="schemas-col-used">{{$t('schema_usage')}}</th>
                  <th class="projects-col-actions"></th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="item in group.items" :key="item.uid" class="schemas-row" @click="openItem(item)">
                  <td>
                    <div class="projects-item">
                      <div class="projects-thumb schemas-thumb" aria-hidden="true">
                        <img v-if="iconSrc(item)" :src="iconSrc(item)" alt="" class="projects-thumb-icon">
                        <span v-else>{{ (item.title || item.uid || '?').charAt(0).toUpperCase() }}</span>
                      </div>
                      <div class="projects-item-text">
                        <div class="templates-name-row">
                          <a class="projects-item-title" :href="detailUrl(item)" dir="auto" @click.stop.prevent="openItem(item)">{{ item.title || item.uid }}</a>
                          <span v-if="item.status === 'draft'" class="templates-badge is-draft" :title="$t('schema_draft_help')">{{$t('draft')}}</span>
                          <v-icon v-if="item.has_schema_issues" small color="warning" :title="$t('schema_has_issues')">mdi-alert-outline</v-icon>
                        </div>
                        <div v-if="item.description" class="templates-description" dir="auto" :title="item.description">{{ item.description }}</div>
                        <div class="templates-uid">
                          {{ item.uid }}<span v-if="item.alias && item.alias !== item.uid" :title="$t('schema_alias_help')"> · {{ item.alias }}</span>
                        </div>
                      </div>
                    </div>
                  </td>
                  <td class="schemas-col-agency">
                    <span v-if="item.agency">{{ item.agency }}</span>
                    <span v-else class="projects-not-shared">–</span>
                  </td>
                  <td class="schemas-col-used">
                    <span v-if="item.project_count" class="schemas-used" :title="projectsLabel(item.project_count)"><v-icon x-small>mdi-check</v-icon>{{$t('schema_in_use')}}</span>
                    <span v-else class="projects-not-shared">{{$t('schema_not_used')}}</span>
                  </td>
                  <td class="projects-col-actions">
                    <v-btn small icon :title="$t('more_options')" :aria-label="$t('more_options') + ': ' + (item.title || item.uid)" aria-haspopup="menu" @click.stop="showMenu($event, item)">
                      <v-icon>mdi-dots-vertical</v-icon>
                    </v-btn>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </v-card>
      </template>

      <v-menu v-model="menu" :position-x="menu_x" :position-y="menu_y" absolute left offset-y>
        <schema-menu-items v-if="menu_item" :item="menu_item" @changed="loadSchemas" @deleted="loadSchemas"></schema-menu-items>
      </v-menu>
    </div>
  </script>

  <script type="text/x-template" id="schema-create-template">
    <div class="container-fluid projects-page schemas-page schemas-form-page">
      <router-link class="members-back" :to="backRoute"><v-icon small>mdi-arrow-left</v-icon>{{ backLabel }}</router-link>

      <div class="projects-head">
        <h1 class="projects-title">
          {{ formTitle }}
          <span v-if="!isCreate && form.title" class="members-collection" dir="auto">{{ form.title }}</span>
        </h1>
      </div>

      <div v-if="initializing" class="page-card page-empty-state">
        <v-progress-circular indeterminate color="primary"></v-progress-circular>
      </div>

      <template v-else>
        <div v-if="!isCreate && reservedRootProperties.length" class="schemas-note is-warning">
          <v-icon small>mdi-alert-outline</v-icon>
          <div>
            <div class="schemas-note-title">{{ $t('reserved_root_properties_report_title') }}</div>
            <div>{{ $t('reserved_root_properties_report_intro') }}
              <code v-for="field in reservedRootProperties" :key="field" class="schemas-code">{{ field }}</code>
            </div>
            <div>{{ $t('reserved_root_properties_report_fix') }}</div>
          </div>
        </div>

        <v-card class="page-card schemas-section">
          <div class="page-card-head">
            <h2 class="page-card-title">{{$t('schema_details')}}</h2>
          </div>
          <div class="schemas-section-body">
            <div class="schemas-grid">
              <div class="schemas-field">
                <label class="schemas-label" for="schema-uid">{{$t('schema_uid')}} <span v-if="isCreate" class="schemas-required">*</span></label>
                <v-text-field
                  id="schema-uid"
                  v-model="form.uid"
                  class="schemas-mono"
                  :disabled="!isCreate"
                  :error="!!uidError"
                  outlined
                  dense
                  hide-details
                  @blur="touched.uid = true"
                ></v-text-field>
                <div v-if="isCreate" class="schemas-message" :class="{'is-error': !!uidError}">{{ uidError || $t('uid_hint') }}</div>
                <div v-else class="schemas-message">{{ $t('schema_uid_locked') }}</div>
              </div>
              <div class="schemas-field">
                <label class="schemas-label" for="schema-title">{{$t('title')}} <span class="schemas-required">*</span></label>
                <v-text-field
                  id="schema-title"
                  v-model="form.title"
                  :error="!!titleError"
                  outlined
                  dense
                  hide-details
                  dir="auto"
                  @blur="touched.title = true"
                ></v-text-field>
                <div v-if="titleError" class="schemas-message is-error">{{ titleError }}</div>
              </div>
              <div class="schemas-field">
                <label class="schemas-label" for="schema-agency">{{$t('agency')}}</label>
                <v-text-field id="schema-agency" v-model="form.agency" outlined dense hide-details dir="auto"></v-text-field>
              </div>
              <div class="schemas-field schemas-field-wide">
                <label class="schemas-label" for="schema-description">{{$t('description')}}</label>
                <v-textarea id="schema-description" v-model="form.description" outlined dense hide-details rows="3" auto-grow dir="auto"></v-textarea>
              </div>
            </div>
          </div>
        </v-card>

        <v-card class="page-card schemas-section">
          <div class="page-card-head">
            <div>
              <h2 class="page-card-title">{{$t('main_schema_file')}} <span v-if="isCreate" class="schemas-required">*</span></h2>
              <div class="page-card-sub">{{ $t(isCreate ? 'main_schema_hint' : 'main_schema_replace_hint') }}</div>
            </div>
            <div class="page-card-actions">
              <v-btn class="page-btn" outlined small @click="$refs.mainInput.click()">
                <v-icon small left>mdi-upload</v-icon>{{ $t(mainFileRows.length ? 'replace_file' : 'choose_file') }}
              </v-btn>
              <input ref="mainInput" type="file" accept="application/json,.json" class="d-none" @change="handleMainFileSelection">
            </div>
          </div>
          <div class="schemas-section-body">
            <div v-if="fileManifestLoading" class="schemas-empty">{{$t('schema_files_loading')}}</div>
            <div v-else-if="!mainFileRows.length" class="schemas-empty">{{$t('no_main_schema_file')}}</div>
            <div v-for="row in mainFileRows" :key="row.key" class="schemas-file" :class="{'is-staged': row.type === 'staged', 'is-replaced': row.type === 'existing' && mainFile}">
              <v-icon small>mdi-code-json</v-icon>
              <span class="schemas-file-name">{{ row.name }}</span>
              <span class="schemas-file-tag" :class="{'is-new': row.type === 'staged'}">{{ row.type === 'staged' ? $t(isCreate ? 'file_selected' : 'file_replaces_current') : $t('file_current') }}</span>
              <span class="schemas-file-size">{{ formatFileSize(row.size) }}</span>
              <v-btn v-if="row.type === 'staged'" icon small :title="$t('remove')" :aria-label="$t('remove') + ': ' + row.name" @click="removeMainFile"><v-icon small>mdi-close</v-icon></v-btn>
              <v-btn v-else-if="row.download_url" icon small :href="row.download_url" target="_blank" :title="$t('download')" :aria-label="$t('download') + ': ' + row.name"><v-icon small>mdi-download-outline</v-icon></v-btn>
            </div>
          </div>
        </v-card>

        <v-card class="page-card schemas-section">
          <div class="page-card-head">
            <div>
              <h2 class="page-card-title">
                {{$t('related_schema_files')}}
                <span v-if="associatedFileRows.length" class="page-group-count">{{ associatedFileRows.length }}</span>
              </h2>
              <div class="page-card-sub">{{$t('related_schema_hint')}}</div>
            </div>
            <div class="page-card-actions">
              <v-btn class="page-btn" outlined small @click="$refs.relatedInput.click()">
                <v-icon small left>mdi-plus</v-icon>{{$t('add_files')}}
              </v-btn>
              <input ref="relatedInput" type="file" accept="application/json,.json" multiple class="d-none" @change="handleAssociatedFilesSelection">
            </div>
          </div>
          <div class="schemas-section-body">
            <div v-if="fileManifestLoading" class="schemas-empty">{{$t('schema_files_loading')}}</div>
            <div v-else-if="!associatedFileRows.length" class="schemas-empty">{{$t('no_related_schema_files')}}</div>
            <div v-for="row in associatedFileRows" :key="row.key" class="schemas-file" :class="{'is-staged': row.type === 'staged'}">
              <v-icon small>mdi-code-json</v-icon>
              <span class="schemas-file-name">{{ row.name }}</span>
              <span v-if="row.type === 'staged'" class="schemas-file-tag is-new">{{ $t('file_will_upload') }}</span>
              <span class="schemas-file-size">{{ formatFileSize(row.size) }}</span>
              <v-btn v-if="row.type === 'staged'" icon small :title="$t('remove')" :aria-label="$t('remove') + ': ' + row.name" @click="removeAssociatedFile(row.staged)"><v-icon small>mdi-close</v-icon></v-btn>
              <template v-else>
                <v-btn v-if="row.download_url" icon small :href="row.download_url" target="_blank" :title="$t('download')" :aria-label="$t('download') + ': ' + row.name"><v-icon small>mdi-download-outline</v-icon></v-btn>
                <v-btn v-if="row.manifest" icon small class="schemas-file-delete" :loading="isDeletingFile(row.manifest.filename)" :title="$t('delete')" :aria-label="$t('delete') + ': ' + row.name" @click="deleteSchemaFile(row.manifest)"><v-icon small>mdi-delete-outline</v-icon></v-btn>
              </template>
            </div>
          </div>
        </v-card>

        <div v-if="formErrorMessage || uploadErrorMessage" class="schemas-note is-error">
          <v-icon small>mdi-alert-circle-outline</v-icon>
          <div>{{ formErrorMessage || uploadErrorMessage }}</div>
        </div>

        <div class="schemas-actions">
          <span v-if="isCreate && !mainFile" class="schemas-actions-hint">{{$t('main_schema_required')}}</span>
          <v-btn class="page-btn" outlined small :disabled="uploading" @click="cancel">{{$t('cancel')}}</v-btn>
          <v-btn class="page-btn page-btn-primary" color="primary" depressed small :loading="uploading" :disabled="isSaveDisabled" @click="submit">{{ submitButtonText }}</v-btn>
        </div>
      </template>
    </div>
  </script>

  <script src="<?php echo base_url();?>vue-app/assets/moment-with-locales.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/vue-i18n.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/vue.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/vuetify.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/axios.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/vue-router.min.js"></script>

  <script>
    <?php
      echo $this->load->view("vue/vue-global-eventbus.js", null, true);
      echo $this->load->view("vue/vue-alert-dialog-component.js", null, true);
      echo $this->load->view("vue/vue-confirm-dialog-component.js", null, true);
      echo $this->load->view("metadata_editor/vue-toast-component.js", null, true);
      echo $this->load->view("metadata_editor/vue-page-confirm-component.js", null, true);
      echo $this->load->view("editor_common/global-site-header-component.js", null, true);
      echo $this->load->view("editor_common/global-sidebar-component.js", null, true);
      echo $this->load->view("schemas/vue-schemas-app.js", array('translations'=>$translations), true);
    ?>
  </script>

</body>
</html>

