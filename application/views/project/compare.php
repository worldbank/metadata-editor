<?php
  $this->load->helper('registry_acl');
  $user = $this->session->userdata('username');
  $user_info = array_merge(array(
    'username' => $user,
    'is_logged_in' => !empty($user),
    'is_admin' => $this->ion_auth->is_admin(),
    'can_access_site_admin' => $this->ion_auth->can_access_site_admin(),
    'can_access_admin_dashboard' => $this->ion_auth->can_access_admin_dashboard(),
  ), function_exists('registry_acl_user_info_flags') ? registry_acl_user_info_flags() : array());
  $page_title = function_exists('t') ? t('project_comparison') : 'Project comparison';
?>
<!DOCTYPE html>
<html>

<head>
  <meta charset="utf-8">
  <title><?php echo html_escape($page_title); ?></title>
  <link rel="icon" href="<?php echo base_url();?>favicon.ico">
  <link href="https://fonts.googleapis.com/css?family=Roboto:100,300,400,500,700,900" rel="stylesheet">
  <link href="<?php echo base_url();?>vue-app/assets/mdi.min.css" rel="stylesheet">
  <link href="<?php echo base_url();?>vue-app/assets/vuetify.min.css" rel="stylesheet">
  <link href="<?php echo base_url();?>vue-app/assets/styles.css?v=<?php echo @filemtime(FCPATH.'vue-app/assets/styles.css');?>" rel="stylesheet">
  <script src="<?php echo base_url();?>vue-app/assets/moment-with-locales.min.js"></script>
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, minimal-ui">
</head>

<body class="layout-top-nav">

  <script>
    var CI = {
      'site_url': '<?php echo site_url(); ?>',
      'base_url': '<?php echo base_url(); ?>',
      'user_info': <?php echo json_encode($user_info); ?>
    };
  </script>

  <div id="app" data-app>
    <div class="wrapper">
    <v-app>
      <vue-global-site-header></vue-global-site-header>
      <global-sidebar active="projects"></global-sidebar>


      <!-- Options Dialog -->
      <v-dialog v-model="showOptionsDialog" max-width="680px" scrollable content-class="page-dialog" persistent>
        <v-card class="page-card">
          <div class="page-dialog-head">
            <div class="page-dialog-title">{{$t('diff_options')}}</div>
            <v-btn icon small @click="showOptionsDialog = false" :aria-label="$t('close')">
              <v-icon small>mdi-close</v-icon>
            </v-btn>
          </div>

          <div class="page-dialog-body">
            <div class="compare-options-grid">
              <div>
                <div class="compare-options-col-title">{{$t('differ_options')}}</div>
                <v-checkbox v-model="diffOptions.showModifications" :label="$t('show_modifications')" hide-details dense style="margin-top: 0; margin-bottom: 6px;"></v-checkbox>
                <v-checkbox v-model="diffOptions.ignoreCase" :label="$t('ignore_case')" hide-details dense style="margin-top: 0; margin-bottom: 6px;"></v-checkbox>
                <v-checkbox v-model="diffOptions.ignoreCaseForKey" :label="$t('ignore_case_for_keys')" hide-details dense style="margin-top: 0; margin-bottom: 12px;"></v-checkbox>

                <div class="page-dialog-label">{{$t('array_diff_method')}}</div>
                <v-radio-group v-model="diffOptions.arrayDiffMethod" hide-details dense style="margin-top: 4px; padding-top: 0;">
                  <v-radio value="lcs" :label="$t('lcs_longest_common_subsequence')" dense style="margin-bottom: 4px;"></v-radio>
                  <v-radio value="unorder-normal" :label="$t('unorder_normal')" dense style="margin-bottom: 4px;"></v-radio>
                  <v-radio value="unorder-array" :label="$t('unorder_array')" dense></v-radio>
                </v-radio-group>
              </div>

              <div>
                <div class="compare-options-col-title">{{$t('viewer_options')}}</div>
                <v-checkbox v-model="diffOptions.lineNumbers" :label="$t('show_line_numbers')" hide-details dense style="margin-top: 0; margin-bottom: 6px;"></v-checkbox>
                <v-checkbox v-model="diffOptions.highlightInlineDiff" :label="$t('highlight_inline_diff')" hide-details dense style="margin-top: 0; margin-bottom: 6px;"></v-checkbox>
                <v-checkbox v-model="diffOptions.hideUnchangedLines" :label="$t('hide_unchanged_lines')" hide-details dense style="margin-top: 0; margin-bottom: 6px;"></v-checkbox>
                <v-checkbox v-model="diffOptions.syntaxHighlight" :label="$t('syntax_highlighting')" hide-details dense style="margin-top: 0; margin-bottom: 6px;"></v-checkbox>
                <v-checkbox v-model="diffOptions.virtual" :label="$t('virtual_scrolling')" hide-details dense style="margin-top: 0;"></v-checkbox>
              </div>
            </div>
          </div>

          <div class="page-dialog-actions">
            <v-btn class="page-btn" text small @click="resetToDefaults">{{$t('reset_to_defaults')}}</v-btn>
            <div style="flex: 1 1 auto;"></div>
            <v-btn class="page-btn" outlined small @click="showOptionsDialog = false">{{$t('cancel')}}</v-btn>
            <v-btn class="page-btn page-btn-primary" color="primary" depressed small @click="applyOptionsAndClose">{{$t('apply_and_compare')}}</v-btn>
          </div>
        </v-card>
      </v-dialog>

      <!-- Project Selection Dialog -->
      <v-dialog v-model="showProjectSelectionDialog" max-width="480px" scrollable content-class="page-dialog" persistent>
        <v-card class="page-card">
          <div class="page-dialog-head">
            <div class="page-dialog-title">{{$t('select_projects_to_compare')}}</div>
            <v-btn icon small @click="showProjectSelectionDialog = false" :aria-label="$t('close')">
              <v-icon small>mdi-close</v-icon>
            </v-btn>
          </div>

          <div class="page-dialog-body">
            <div class="page-dialog-section">
              <label class="page-dialog-label">{{$t('project')}} 1</label>
              <v-text-field
                v-model="project1Id"
                class="page-field"
                dense
                outlined
                clearable
                hide-details
                :placeholder="$t('enter_project_id_placeholder')"
              ></v-text-field>
            </div>

            <div class="page-dialog-section">
              <label class="page-dialog-label">{{$t('project')}} 2</label>
              <v-text-field
                v-model="project2Id"
                class="page-field"
                dense
                outlined
                clearable
                hide-details
                :placeholder="$t('enter_project_id_placeholder')"
              ></v-text-field>
            </div>

            <div v-if="validationErrors.sameId || validationErrors.differentTypes" class="page-dialog-note is-error" role="alert" style="margin-top: 12px;">
              <div v-if="validationErrors.sameId">{{ validationErrors.sameId }}</div>
              <div v-if="validationErrors.differentTypes">{{ validationErrors.differentTypes }}</div>
            </div>

            <div v-if="isValidating" style="text-align: center; margin-top: 12px;">
              <v-progress-circular indeterminate size="20" color="primary"></v-progress-circular>
              <div style="font-size: 12px; color: #5c6378; margin-top: 4px;">{{$t('validating_projects')}}</div>
            </div>
          </div>

          <div class="page-dialog-actions">
            <v-btn class="page-btn" outlined small @click="showProjectSelectionDialog = false">{{$t('cancel')}}</v-btn>
            <v-btn
              class="page-btn page-btn-primary"
              color="primary"
              depressed
              small
              @click="compareSelectedProjects"
              :disabled="!project1Id || !project2Id || validationErrors.sameId || validationErrors.differentTypes || isValidating"
            >
              {{$t('compare_projects')}}
            </v-btn>
          </div>
        </v-card>
      </v-dialog>

      <div class="container-fluid projects-page" v-cloak>
        <a href="<?php echo site_url('editor'); ?>" class="members-back">
          <v-icon small>mdi-arrow-left</v-icon>
          <span>{{$t('projects')}}</span>
        </a>

        <div class="projects-head">
          <h1 class="projects-title">{{$t('project_comparison')}}</h1>
          <div class="projects-head-actions">
            <v-btn class="page-btn" outlined small @click="openProjectSelectionDialog">
              <v-icon left small>mdi-magnify</v-icon>
              {{$t('select_projects')}}
            </v-btn>
            <v-btn class="page-btn" outlined small @click="openOptionsDialog" :title="$t('diff_options')">
              <v-icon left small>mdi-cog-outline</v-icon>
              {{$t('diff_options')}}
            </v-btn>
          </div>
        </div>

        <!-- Loading State -->
        <v-card v-if="is_loading" class="page-card schemas-section">
          <div class="text-center pa-8">
            <v-progress-circular indeterminate color="primary" size="36"></v-progress-circular>
            <div class="mt-3" style="font-size: 13.5px; color: #5c6378;">{{$t('loading_projects')}}</div>
          </div>
        </v-card>

        <!-- Error State -->
        <div v-else-if="error_message" class="schemas-note is-error" role="alert">
          <v-icon small>mdi-alert-circle-outline</v-icon>
          <div>{{ error_message }}</div>
        </div>

        <!-- Missing Parameters -->
        <div v-else-if="!project1_id || !project2_id" class="schemas-note is-warning" role="status">
          <v-icon small>mdi-alert-outline</v-icon>
          <div>
            <div class="schemas-note-title">{{$t('missing_project_parameters')}}</div>
            <div>{{$t('provide_both_project_parameters')}}</div>
            <div class="mt-1"><strong>{{$t('example')}}:</strong> <code>/editor/compare?project1=123&amp;project2=456</code></div>
          </div>
        </div>

        <!-- Validation Errors on Page Load -->
        <div v-else-if="validationErrors.sameId || validationErrors.differentTypes" class="schemas-note is-error" role="alert">
          <v-icon small>mdi-alert-circle-outline</v-icon>
          <div>
            <div class="schemas-note-title">{{$t('project_comparison_error')}}</div>
            <div v-if="validationErrors.sameId">{{ validationErrors.sameId }}</div>
            <div v-if="validationErrors.differentTypes">{{ validationErrors.differentTypes }}</div>
            <div class="mt-3">
              <v-btn class="page-btn page-btn-primary" color="primary" depressed small @click="openProjectSelectionDialog">
                <v-icon left small>mdi-magnify</v-icon>
                {{$t('select_different_projects')}}
              </v-btn>
            </div>
          </div>
        </div>

        <!-- Projects Not Found -->
        <div v-else-if="!project1 || !project2" class="schemas-note is-warning" role="status">
          <v-icon small>mdi-alert-outline</v-icon>
          <div>
            <div class="schemas-note-title">{{$t('projects_not_found')}}</div>
            <div v-if="!project1">{{$t('project_1_not_found', {id: project1_id})}}</div>
            <div v-if="!project2">{{$t('project_2_not_found', {id: project2_id})}}</div>
          </div>
        </div>

        <!-- Auto-comparison in progress -->
        <v-card v-else-if="is_comparing" class="page-card schemas-section">
          <div class="text-center pa-8">
            <v-progress-circular indeterminate color="primary" size="36"></v-progress-circular>
            <div class="mt-3" style="font-size: 14px; font-weight: 500;">{{$t('comparing_projects')}}</div>
            <div class="mt-1" style="font-size: 13px; color: #5c6378;">{{ project1.title }} vs {{ project2.title }}</div>
          </div>
        </v-card>

        <!-- Comparison Results -->
        <div v-if="diff_html">
          <div class="compare-projects-grid">
            <v-card class="page-card compare-project-card">
              <h2 class="compare-project-title" dir="auto">{{ project1.title }}</h2>
              <div class="compare-project-meta">
                <span><strong>IDNO:</strong> {{ project1.idno }}</span>
                <span><strong>Type:</strong> {{ project1.type }}</span>
              </div>
            </v-card>

            <v-card class="page-card compare-project-card">
              <h2 class="compare-project-title" dir="auto">{{ project2.title }}</h2>
              <div class="compare-project-meta">
                <span><strong>IDNO:</strong> {{ project2.idno }}</span>
                <span><strong>Type:</strong> {{ project2.type }}</span>
              </div>
            </v-card>
          </div>

          <v-card class="page-card schemas-section">
            <div class="compare-legend-bar">
              <div class="compare-legend-items">
                <span class="compare-legend-item">
                  <span class="compare-legend-swatch is-modified"></span>
                  {{$t('modifications')}}
                </span>
                <span class="compare-legend-item">
                  <span class="compare-legend-swatch is-removed"></span>
                  {{$t('deletions')}}
                </span>
                <span class="compare-legend-item">
                  <span class="compare-legend-swatch is-added"></span>
                  {{$t('additions')}}
                </span>
              </div>
              <v-switch
                v-model="diffOptions.hideUnchangedLines"
                :label="$t('hide_unchanged_lines')"
                hide-details
                dense
                @change="renderDiff"
                class="mt-0 pt-0"
              ></v-switch>
            </div>
          </v-card>

          <v-card class="page-card schemas-section">
            <div class="compare-diff-body">
              <div class="json-diff-container" v-if="!diff_html"></div>
              <div v-html="diff_html" v-if="diff_html"></div>
            </div>
          </v-card>

          <!-- Variables Diff (microdata/survey only) -->
          <v-card class="page-card schemas-section" v-if="project1 && ['survey','microdata'].includes(project1.type)">
            <div class="page-card-head">
              <h2 class="page-card-title">{{$t('variables_comparison')}}</h2>
            </div>

            <div v-if="is_loading_variables" class="text-center pa-6">
              <v-progress-circular indeterminate size="28" color="primary"></v-progress-circular>
              <div class="mt-2" style="font-size: 12.5px; color: #5c6378;">{{$t('loading_variables')}}</div>
            </div>

            <div v-else-if="variables_diff_error" class="schemas-section-body">
              <div class="schemas-note is-error" role="alert">{{ variables_diff_error }}</div>
            </div>

            <div v-else-if="variables_diff" class="schemas-section-body">
              <div class="projects-tabs" style="margin-bottom: 14px;">
                <button type="button" class="projects-tab" :class="{ 'is-on': variables_diff_filter === 'changed' }" @click="variables_diff_filter = 'changed'">
                  {{$t('all_changes')}} <span class="projects-count">{{ totalVariableChanges }}</span>
                </button>
                <button type="button" class="projects-tab" :class="{ 'is-on': variables_diff_filter === 'modified' }" @click="variables_diff_filter = 'modified'">
                  {{$t('modifications')}} <span class="projects-count">{{ variables_diff.modified.length }}</span>
                </button>
                <button type="button" class="projects-tab" :class="{ 'is-on': variables_diff_filter === 'added' }" @click="variables_diff_filter = 'added'">
                  {{$t('additions')}} <span class="projects-count">{{ variables_diff.added.length }}</span>
                </button>
                <button type="button" class="projects-tab" :class="{ 'is-on': variables_diff_filter === 'removed' }" @click="variables_diff_filter = 'removed'">
                  {{$t('deletions')}} <span class="projects-count">{{ variables_diff.removed.length }}</span>
                </button>
                <button type="button" class="projects-tab" :class="{ 'is-on': variables_diff_filter === 'unchanged' }" @click="variables_diff_filter = 'unchanged'">
                  {{$t('n_unchanged')}} <span class="projects-count">{{ variables_diff.unchanged.length }}</span>
                </button>
              </div>

              <div v-if="filteredVariablesDiff.length === 0" class="schemas-note is-info" role="status">
                {{$t('no_variable_differences')}}
              </div>

              <v-data-table
                v-else
                :headers="variablesTableHeaders"
                :items="filteredVariablesDiff"
                :items-per-page="25"
                dense
                :footer-props="{'items-per-page-options': [10, 25, 50, 100, -1]}"
              >
                <template v-slot:item.status="{ item }">
                  <span
                    class="templates-badge"
                    :class="item.status === 'modified' ? 'is-draft' : item.status === 'added' ? 'is-default' : item.status === 'removed' ? 'is-error' : ''"
                  >
                    {{ item.status }}
                  </span>
                </template>
                <template v-slot:item.labl1="{ item }">
                  <span :style="item.status === 'removed' ? 'color: #b42318;' : ''">{{ item.labl1 }}</span>
                </template>
                <template v-slot:item.labl2="{ item }">
                  <span :style="item.status === 'added' ? 'color: #067647;' : ''">{{ item.labl2 }}</span>
                </template>
              </v-data-table>
            </div>
          </v-card>
        </div>
      </div>

    </v-app>
    </div>
  </div>

  <!-- Vue.js and dependencies -->
  <script src="<?php echo base_url();?>vue-app/assets/vue.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/vuetify.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/vue-router.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/vuex.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/axios.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/vue-i18n.min.js"></script>
  
  <!-- JSON Diff Library -->
  <script src="<?php echo base_url();?>vue-app/assets/json-diff-kit/json-diff-kit.umd.min.js"></script>
  <link href="<?php echo base_url();?>vue-app/assets/json-diff-kit/viewer.css" rel="stylesheet">

  <script>
    <?php echo $this->load->view('editor_common/global-site-header-component.js', null, true); ?>
    <?php echo $this->load->view('editor_common/global-sidebar-component.js', null, true); ?>

    // Vue i18n setup
    const translation_messages = {
      default: <?php echo json_encode($translations, JSON_HEX_APOS); ?>
    };
    
    const i18n = new VueI18n({
      locale: 'default',
      fallbackLocale: 'default',
      messages: translation_messages
    });


    // Vuetify setup
    const vuetify = new Vuetify({
      theme: {
        themes: {
          light: {
            primary: '#526bc7',
            'primary-dark': '#0c1a4d',
            secondary: '#424242',
            accent: '#82B1FF',
            error: '#b42318',
            info: '#526bc7',
            success: '#067647',
            warning: '#b54708'
          }
        }
      }
    });

    // Vue app
    const vue_app = new Vue({
      el: '#app',
      i18n,
      vuetify,
      data: {
        // Get project IDs from URL query string
        project1_id: new URLSearchParams(window.location.search).get('project1'),
        project2_id: new URLSearchParams(window.location.search).get('project2'),
        is_loading: false,
        is_comparing: false,
        error_message: null,
        project1: null,
        project2: null,
        project1_json: null,
        project2_json: null,
        diff_html: null,
        showOptionsDialog: false,
        showProjectSelectionDialog: false,
        
        // Project Selection
        project1Id: '',
        project2Id: '',
        project1Info: null,
        project2Info: null,
        validationErrors: {
          sameId: '',
          differentTypes: ''
        },
        isValidating: false,
        
        // Diff Options
        diffOptions: {
          // Differ Options
          detectCircular: true,
          maxDepth: null,
          showModifications: true,
          arrayDiffMethod: 'lcs',
          ignoreCase: false,
          ignoreCaseForKey: false,
          recursiveEqual: true,
          
          // Viewer Options
          indent: 2,
          lineNumbers: true,
          highlightInlineDiff: true,
          hideUnchangedLines: false,
          syntaxHighlight: false,
          virtual: false,
          inlineDiffOptions: {
            mode: 'word',
            wordSeparator: ' '
          }
        },

        // Variables diff
        is_loading_variables: false,
        variables_diff: null,
        variables_diff_error: null,
        variables_diff_filter: 'changed'
      },
      mounted() {
        if (this.project1_id && this.project2_id) {
          this.loadProjects();
        }
      },
      watch: {
        project1Id() {
          if (this.project1Id && this.project2Id) {
            this.validateProjects();
          } else {
            this.validationErrors.sameId = '';
            this.validationErrors.differentTypes = '';
          }
        },
        project2Id() {
          if (this.project1Id && this.project2Id) {
            this.validateProjects();
          } else {
            this.validationErrors.sameId = '';
            this.validationErrors.differentTypes = '';
          }
        }
      },
      computed: {
        variablesTableHeaders() {
          return [
            { text: this.$t('var_status'), value: 'status', sortable: true, width: '110px' },
            { text: this.$t('fid'),        value: 'fid',    sortable: true, width: '80px' },
            { text: this.$t('variable'),   value: 'name',   sortable: true },
            { text: this.$t('label_in_p1'), value: 'labl1', sortable: false },
            { text: this.$t('label_in_p2'), value: 'labl2', sortable: false },
          ];
        },
        filteredVariablesDiff() {
          if (!this.variables_diff) return [];
          const { modified, added, removed, unchanged } = this.variables_diff;
          const f = this.variables_diff_filter;
          if (f === 'modified')  return modified.map(v =>  ({ ...v, status: 'modified' }));
          if (f === 'added')     return added.map(v =>     ({ ...v, status: 'added' }));
          if (f === 'removed')   return removed.map(v =>   ({ ...v, status: 'removed' }));
          if (f === 'unchanged') return unchanged.map(v => ({ ...v, status: 'unchanged' }));
          return [
            ...modified.map(v =>  ({ ...v, status: 'modified' })),
            ...added.map(v =>     ({ ...v, status: 'added' })),
            ...removed.map(v =>   ({ ...v, status: 'removed' }))
          ];
        },
        totalVariableChanges() {
          if (!this.variables_diff) return 0;
          return this.variables_diff.modified.length
               + this.variables_diff.added.length
               + this.variables_diff.removed.length;
        }
      },
      methods: {
        loadProjects() {
          this.is_loading = true;
          this.error_message = null;
          const vm = this;
          
          // First, validate projects before loading metadata
          this.validateProjectsBeforeLoading()
            .then(() => {
              // If validation passes, proceed with loading metadata
              return vm.loadProjectMetadata();
            })
            .catch(error => {
              console.error('Validation failed:', error);
              vm.error_message = error.message || vm.$t('project_validation_failed');
              vm.is_loading = false;
            });
        },

        validateProjectsBeforeLoading() {
          return new Promise((resolve, reject) => {            
            // Fetch basic info for both projects to validate types
            Promise.all([
              axios.get(CI.site_url + '/api/editor/basic_info/' + this.project1_id),
              axios.get(CI.site_url + '/api/editor/basic_info/' + this.project2_id)
            ])
            .then(([project1Response, project2Response]) => {
              const project1Info = project1Response.data?.project;
              const project2Info = project2Response.data?.project;

              // Check if projects exist
              if (!project1Info) {
                reject(new Error(`Project 1 (ID: ${this.project1_id}) not found or you don't have access to it.`));
                return;
              }
              
              if (!project2Info) {
                reject(new Error(`Project 2 (ID: ${this.project2_id}) not found or you don't have access to it.`));
                return;
              }

              // Check if project IDs are the same
              if (project1Info.id === project2Info.id) {
                 reject(new Error('Cannot compare a project with itself. Please select different projects.'));
                return;
              }

              // Check if project types match
              if (project1Info.type !== project2Info.type) {
                reject(new Error(`Cannot compare projects of different types. Project 1 is "${project1Info.type}" and Project 2 is "${project2Info.type}".`));
                return;
              }

              // Store basic project info for later use
              this.project1 = project1Info;
              this.project2 = project2Info;

              resolve();
            })
            .catch(error => {
              console.error('Error validating projects:', error);
              if (error.response && error.response.status === 404) {
                reject(new Error('One or both projects not found or you don\'t have access to them.'));
              } else if (error.response && error.response.status === 403) {
                reject(new Error('You don\'t have permission to access one or both projects.'));
              } else {
                reject(new Error('Error validating projects: ' + (error.message || 'Unknown error')));
              }
            });
          });
        },

        loadProjectMetadata() {
          const vm = this;
          
          // Now load the full metadata for both projects (variables excluded for microdata/survey)
          const fetchProjectMetadata = (projectId) => {
            return axios.get(CI.site_url + '/api/editor/json/' + projectId + '?exclude_variables=1')
              .then(response => {
                return response.data;
              });
          };
          
          return Promise.all([
            fetchProjectMetadata(this.project1_id),
            fetchProjectMetadata(this.project2_id)
          ])
          .then(([project1Json, project2Json]) => {
            vm.project1_json = project1Json;
            vm.project2_json = project2Json;
            vm.is_loading = false;
            
            // Auto-compare after metadata is loaded
            vm.$nextTick(() => {
              vm.renderDiff();
            });

            // Load variables diff for microdata/survey projects
            if (['survey', 'microdata'].includes(vm.project1.type)) {
              vm.loadVariablesDiff();
            }
          })
          .catch(error => {
            console.error('Error loading project metadata:', error);
            vm.error_message = vm.getErrorMessage(error);
            vm.is_loading = false;
          });
        },        
        renderDiff() {
          if (!this.project1_json || !this.project2_json) return;
          
          try {
            if (typeof JsonDiffKit === 'undefined') {
              console.error('JsonDiffKit library not loaded');
              this.diff_html = '<div class="error">JSON diff library not loaded. Please refresh the page.</div>';
              return;
            }
            
            // temporary container for React rendering
            const tempContainer = document.createElement('div');
            
            // Create differ instance with options
            const differOptions = {
              detectCircular: this.diffOptions.detectCircular,
              maxDepth: this.diffOptions.maxDepth || undefined,
              showModifications: this.diffOptions.showModifications,
              arrayDiffMethod: this.diffOptions.arrayDiffMethod,
              ignoreCase: this.diffOptions.ignoreCase,
              ignoreCaseForKey: this.diffOptions.ignoreCaseForKey,
              recursiveEqual: this.diffOptions.recursiveEqual
            };
            const differ = new JsonDiffKit.Differ(differOptions);
            const diff = differ.diff(this.project1_json, this.project2_json);

            /*
            all options available:
            const d = new Differ({
                    detectCircular: true,
                    maxDepth: null,
                    showModifications: true,
                    arrayDiffMethod: 'lcs',
                    ignoreCase: true,
                    ignoreCaseForKey: true,
                    recursiveEqual: true
                    });
                    const diff = d.diff(before, after);

                    const viewerProps = {
                    indent: 4,
                    lineNumbers: true,
                    highlightInlineDiff: true,
                    inlineDiffOptions: {
                        mode: 'word',
                        wordSeparator: ' '
                    },
                    hideUnchangedLines: true,
                    syntaxHighlight: false,
                    virtual: false
                    };
            */
            
            // Create viewer instance with options
            const viewerOptions = {
              diff: diff,
              indent: this.diffOptions.indent || 2,
              lineNumbers: this.diffOptions.lineNumbers,
              highlightInlineDiff: this.diffOptions.highlightInlineDiff,
              hideUnchangedLines: this.diffOptions.hideUnchangedLines,
              inlineDiffOptions: {
                mode: this.diffOptions.inlineDiffOptions.mode || 'word',
                wordSeparator: this.diffOptions.inlineDiffOptions.wordSeparator || ' '
              },
              syntaxHighlight: this.diffOptions.syntaxHighlight,
              virtual: this.diffOptions.virtual
            };
            const viewer = new JsonDiffKit.Viewer(viewerOptions);
            
            //render directly into the Vue template
            const diffContainer = document.querySelector('.json-diff-container');
            if (diffContainer) {
              const root = JsonDiffKit.ReactDOM.createRoot(diffContainer);
              root.render(JsonDiffKit.React.createElement(viewer.render));
            } else {
              // Fallback: render to temp container and extract HTML
              const root = JsonDiffKit.ReactDOM.createRoot(tempContainer);
              root.render(JsonDiffKit.React.createElement(viewer.render));
              
              setTimeout(() => {
                this.diff_html = tempContainer.innerHTML;
              }, 100);
            }
            
          } catch (error) {
            console.error('Error creating visual diff:', error);
            this.diff_html = '<div class="error">Error creating diff: ' + error.message + '</div>';
          }
        },
        
        
        canCompare() {
          return this.project1 && this.project2 && this.project1.id !== this.project2.id;
        },
        
        getErrorMessage(error) {
          if (error.response && error.response.data) {
            if (error.response.data.message) {
              return error.response.data.message;
            }
            if (error.response.data.error) {
              return error.response.data.error;
            }
            return JSON.stringify(error.response.data);
          }
          return error.message || 'An error occurred';
        },
        
        openOptionsDialog() {
          this.showOptionsDialog = true;
        },
        
        applyOptionsAndCompare() {
          this.renderDiff();
        },
        
        applyOptionsAndClose() {
          this.renderDiff();
          this.showOptionsDialog = false;
        },
        
        resetToDefaults() {
          this.diffOptions = {
            // Differ Options
            showModifications: true,
            arrayDiffMethod: 'lcs',
            ignoreCase: false,
            ignoreCaseForKey: false,
            maxDepth: null,
            
          // Viewer Options
          lineNumbers: true,
          highlightInlineDiff: true,
          hideUnchangedLines: false,
          syntaxHighlight: false,
          virtual: true
          };
        },
        
        // Project Selection Methods
        openProjectSelectionDialog() {
          this.showProjectSelectionDialog = true;
          // Pre-populate with current project IDs if they exist
          if (this.project1_id) {
            this.project1Id = this.project1_id;
          }
          if (this.project2_id) {
            this.project2Id = this.project2_id;
          }
          // Validate if both IDs are already filled
          if (this.project1Id && this.project2Id) {
            this.validateProjects();
          }
        },
        
        validateProjects() {
          // Clear previous errors
          this.validationErrors.sameId = '';
          this.validationErrors.differentTypes = '';
          
          // Check if both IDs are provided
          if (!this.project1Id || !this.project2Id) {
            return;
          }
          
          // Check if IDs are the same
          if (this.project1Id === this.project2Id) {
            this.validationErrors.sameId = 'Cannot compare a project with itself. Please enter different project IDs.';
            return;
          }
          
          // Fetch project information for type validation
          this.isValidating = true;
          const vm = this;
          
          Promise.all([
            this.fetchProjectInfo(this.project1Id),
            this.fetchProjectInfo(this.project2Id)
          ])
          .then(([project1Info, project2Info]) => {
            vm.project1Info = project1Info;
            vm.project2Info = project2Info;
            
            // Check if both projects exist
            if (!project1Info) {
              vm.validationErrors.differentTypes = 'Project 1 not found.';
            } else if (!project2Info) {
              vm.validationErrors.differentTypes = 'Project 2 not found.';
            } else if (project1Info.type !== project2Info.type) {
              vm.validationErrors.differentTypes = `Cannot compare projects of different types. Project 1 is "${project1Info.type}" and Project 2 is "${project2Info.type}".`;
            }
            
            vm.isValidating = false;
          })
          .catch(error => {
            console.error('Error validating projects:', error);
            vm.validationErrors.differentTypes = 'Error validating projects. Please check the project IDs.';
            vm.isValidating = false;
          });
        },
        
        fetchProjectInfo(projectId) {
          const url = CI.site_url + '/api/editor/basic_info/' + projectId;
          
          return axios.get(url)
            .then(response => {
              if (response.data && response.data.project) {
                return response.data.project;
              }
              return null;
            })
            .catch(error => {
              console.error('Error fetching project info:', error);
              return null;
            });
        },
        
        loadVariablesDiff() {
          const vm = this;
          this.is_loading_variables = true;
          this.variables_diff = null;
          this.variables_diff_error = null;

          const fetchAllVariables = (projectId) => {
            // The API returns at most 500 rows per request: keep paging until total is reached.
            const limit = 500;
            let all = [];
            const fetchPage = (offset) => {
              return axios.get(CI.site_url + '/api/variables/' + projectId + '?limit=' + limit + '&offset=' + offset)
                .then(response => {
                  const vars = response.data.variables || [];
                  all = all.concat(vars);
                  const total = response.data.total || 0;
                  const nextOffset = offset + vars.length;
                  if (vars.length > 0 && nextOffset < total) {
                    return fetchPage(nextOffset);
                  }
                  return all;
                });
            };
            return fetchPage(0);
          };

          Promise.all([
            fetchAllVariables(this.project1_id),
            fetchAllVariables(this.project2_id)
          ])
          .then(([vars1, vars2]) => {
            const map1 = {};
            const map2 = {};
            vars1.forEach(v => { map1[v.name] = v; });
            vars2.forEach(v => { map2[v.name] = v; });

            const modified  = [];
            const added     = [];
            const removed   = [];
            const unchanged = [];

            vars1.forEach(v => {
              if (!map2[v.name]) {
                removed.push({ name: v.name, fid: v.fid, labl1: v.labl || '', labl2: '' });
              } else if ((v.labl || '') !== (map2[v.name].labl || '')) {
                modified.push({ name: v.name, fid: v.fid, labl1: v.labl || '', labl2: map2[v.name].labl || '' });
              } else {
                unchanged.push({ name: v.name, fid: v.fid, labl1: v.labl || '', labl2: map2[v.name].labl || '' });
              }
            });

            vars2.forEach(v => {
              if (!map1[v.name]) {
                added.push({ name: v.name, fid: v.fid, labl1: '', labl2: v.labl || '' });
              }
            });

            vm.variables_diff = { modified, added, removed, unchanged };
            vm.is_loading_variables = false;
          })
          .catch(error => {
            console.error('Error loading variables diff:', error);
            vm.variables_diff_error = vm.getErrorMessage(error);
            vm.is_loading_variables = false;
          });
        },

        compareSelectedProjects() {
          if (!this.project1Id || !this.project2Id || this.validationErrors.sameId || this.validationErrors.differentTypes || this.isValidating) {
            return;
          }
          
          // Update URL with new project IDs
          const newUrl = new URL(window.location);
          newUrl.searchParams.set('project1', this.project1Id);
          newUrl.searchParams.set('project2', this.project2Id);
          
          // Navigate to new URL
          window.location.href = newUrl.toString();
        }
      }
    });
  </script>

</body>
</html>
