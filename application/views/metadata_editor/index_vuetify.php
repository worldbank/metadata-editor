<!DOCTYPE html >
<html>
<head>
  <link rel="icon" href="<?php echo base_url();?>favicon.ico">
  <link href="https://fonts.googleapis.com/css?family=Roboto:400,500,700&display=swap" rel="stylesheet">
  <link href="<?php echo base_url();?>vue-app/assets/mdi.min.css" rel="stylesheet">
  <link href="<?php echo base_url();?>vue-app/assets/vuetify.min.css" rel="stylesheet">
  <link href="<?php echo base_url();?>vue-app/assets/editor-bs-compat.css" rel="stylesheet" >
  <script src="<?php echo base_url();?>vue-app/assets/collapse-toggle.js"></script>

  <link href="<?php echo base_url();?>vue-app/assets/splitpanes.css" rel="stylesheet">
  <!-- Leaflet CSS -->
  <link rel="stylesheet" href="<?php echo base_url();?>vue-app/assets/leaflet.css" />
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, minimal-ui">
  <style>[v-cloak]{display:none !important;}
  .global-registry-scalar-field-input--picker input,
  .global-registry-scalar-field-input--picker .v-input__slot { cursor: pointer; }
  /* Clear, then picker, then issues — dots stay rightmost inside the field */
  .global-registry-scalar-field-input .v-input__append-inner {
    display: flex;
    flex-direction: row;
    align-items: center;
  }
  .global-registry-scalar-field-input--picker .v-input__append-inner .v-input__icon--clear {
    order: 1;
  }
  .global-registry-scalar-field-input .v-input__append-inner > span.d-inline-flex {
    order: 2;
  }
  .translation-edit { font-size: 0.875rem; background: #fff; color: #222; }
  .translation-edit h5 { font-size: 1.05rem; }
  .translation-toolbar { position: sticky; top: 0; z-index: 6; background: #fff; padding: 16px 0 10px; border-bottom: 1px solid #e0e0e0; }
  .translation-language-list { max-height: 360px; overflow-y: auto; border: 1px solid #eee; }
  .translation-lang-chip { min-width: 36px; justify-content: center; font-weight: 600; letter-spacing: 0.03em; }
  .translation-language-list .v-list-item--active { background: #e3f2fd; }
  .translation-language-search.v-text-field--outlined.v-input--dense .v-input__slot { min-height: 36px !important; }
  .translation-toolbar .d-flex { gap: 8px; }
  .translation-complete { display: flex; align-items: center; gap: 12px; margin-top: 8px; }
  .translation-complete-track { flex: 1; height: 8px; background: #eceff1; border-radius: 999px; overflow: hidden; }
  .translation-complete-fill { height: 100%; background: #1976d2; border-radius: 999px; }
  .translation-complete-meta { font-size: 0.75rem; color: #555; white-space: nowrap; }
  .translation-complete-meta span { color: #1976d2; font-weight: 600; margin-left: 6px; }
  .translation-board { background: linear-gradient(to right, #f3f5f7 50%, #fff 50%); }
  .translation-pair { display: grid; grid-template-columns: 1fr 1fr; column-gap: 0; width: 100%; }
  .translation-col { min-width: 0; overflow-x: auto; padding: 8px 16px; background: transparent; }
  .translation-source { white-space: pre-wrap; overflow-x: auto; background: #e8eef3; border: 0; padding: 6px 8px; min-height: 32px; font-size: 0.875rem; color: #222; line-height: 1.5; }
  .translation-source--area { min-height: 84px; }
  .translation-grid-head { position: sticky; top: 0; z-index: 4; font-size: 0.8125rem; font-weight: 600; color: #222; background: linear-gradient(to right, #f3f5f7 50%, #fff 50%); padding-top: 8px; border-bottom: 1px solid #c8c8c8; }
  .translation-section-title { margin: 1.25rem 0 0.35rem; padding: 0 16px 0.35rem; font-size: 0.95rem; font-weight: 600; color: #111; }
  .translation-field { padding: 8px 0 10px; background: transparent; border-bottom: 1px solid #d0d0d0; }
  .translation-field-title { padding: 8px 16px 4px; font-size: 0.8125rem; font-weight: 600; color: #222; }
  .translation-sublabel { font-size: 0.75rem; font-weight: 600; color: #555; margin-bottom: 2px; }
  .translation-idx { display: inline-block; min-width: 1.4rem; color: #666; font-weight: 600; }
  .translation-col .table { width: max-content; min-width: 100%; margin-bottom: 0; background: transparent; }
  .translation-col .table th,
  .translation-col .table td { font-size: 0.8125rem; padding: 0.4rem 0.5rem; vertical-align: middle; background: transparent; border: 0; border-bottom: 1px solid #d0d0d0; }
  .translation-col .table thead th { font-weight: 600; color: #222; white-space: nowrap; background: transparent; border-bottom: 1px solid #bdbdbd; }
  .translation-col .table .translation-source { min-height: 0; padding: 4px 6px; display: block; }
  .translation-col .table tbody tr:last-child td { border-bottom: 0; }
  .translation-col .table th:first-child,
  .translation-col .table td:first-child { width: 2.25rem; color: #666; }
  .translation-edit .form-control { font-size: 0.875rem; background: #e8eef3; border-color: #cfcfcf; }
  </style>
</head>

<body class="hold-transition sidebar-mini layout-fixed">


  <?php
      $user=$this->session->userdata('username');
      $this->load->helper('user_access');

      $user_info=array_merge(array(
        'username'=> $user,
        'is_logged_in'=> !empty($user),
        'is_admin'=> $this->ion_auth->is_admin(),
        'can_access_site_admin'=> $this->ion_auth->can_access_site_admin(),
        'can_access_admin_dashboard'=> $this->ion_auth->can_access_admin_dashboard(),
        'metadata_assessment_enabled'=> metadata_assessment_enabled(),
      ), site_features_user_info());
      
    ?>

    <script>
        var CI = {
          'site_url': '<?php echo site_url();?>',
          'base_url': '<?php echo site_url();?>',
          'base_asset_url': '<?php echo base_url();?>',
          'user_info': <?php echo json_encode($user_info); ?>
        }; 
        let sid='<?php echo $sid;?>';
        let project_template_uid=<?php echo json_encode(isset($template_uid) ? $template_uid : ''); ?>;
    </script>

  <div id="app" data-app>
    <?php echo $this->load->view("metadata_editor/layout.php",null,true); ?>
  </div>

  <script src="<?php echo base_url();?>vue-app/assets/vue.min.js"></script>
  <script src="<?php echo base_url(); ?>vue-app/assets/vue-router.min.js"></script>
  <script src="<?php echo base_url(); ?>vue-app/assets/vuex.min.js"></script>
  <script src="<?php echo base_url(); ?>vue-app/assets/axios.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/vuetify.min.js"></script>
  <script src="<?php echo base_url(); ?>vue-app/assets/session_channel.js"></script>
  <script src="<?php echo base_url(); ?>vue-app/assets/global-session-handler.js"></script>
  <script src="<?php echo base_url(); ?>vue-app/assets/global-login-plugin.js"></script>
  <script src="<?php echo base_url(); ?>vue-app/assets/lodash.min.js"></script>
  <script src="<?php echo base_url(); ?>vue-app/assets/vue-deepset.min.js"></script>
  <script src="<?php echo base_url(); ?>vue-app/assets/ajv.min.js"></script>
  <script src="<?php echo base_url(); ?>vue-app/assets/deepdash.min.js"></script>
  <script src="<?php echo base_url(); ?>vue-app/assets/moment-with-locales.min.js"></script>
  <script src="<?php echo base_url(); ?>vue-app/assets/vue-i18n.js"></script>
  
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.13.0/css/all.min.css" crossorigin="anonymous" />   
    
  <script src="<?php echo base_url(); ?>vue-app/assets/vue-scrollto.js"></script>
  <script src="<?php echo base_url(); ?>vue-app/assets/vee-validate.full.min.js"></script>
  <script src="<?php echo base_url(); ?>vue-app/assets/splitpanes.umd.min.js"></script>
    
  <script src="<?php echo base_url(); ?>vue-app/assets/sortable.min.js"></script>
  <script src="<?php echo base_url(); ?>vue-app/assets/vuedraggable.umd.min.js"></script>

  <script src="<?php echo base_url(); ?>vue-app/assets/vue-json-pretty.min.js"></script>
  <link rel="stylesheet" href="<?php echo base_url(); ?>vue-app/assets/vue-json-pretty.min.css">
  <!-- Leaflet JS -->
  <script src="<?php echo base_url();?>vue-app/assets/leaflet.js"></script>
  <!-- Chart.js for data visualization -->
  <script src="<?php echo base_url();?>vue-app/assets/chart.min.js"></script>
  <link href="<?php echo base_url();?>vue-app/assets/styles.css?v=<?php echo @filemtime(FCPATH.'vue-app/assets/styles.css');?>" rel="stylesheet">
  <link href="<?php echo base_url();?>vue-app/assets/project-preview.css" rel="stylesheet">

  <script src="<?php echo base_url();?>vue-app/assets/json-diff-kit/json-diff-kit.umd.min.js"></script>
  <link href="<?php echo base_url();?>vue-app/assets/json-diff-kit/viewer.css" rel="stylesheet">




  <?php echo $this->load->view("metadata_editor/index_vuetify_main_app",null,true);?>

  <script>
    
    const translation_messages = {
      default: <?php echo json_encode($translations,JSON_HEX_APOS);?>
    }

    const i18n = new VueI18n({
      locale: 'default',
      messages: translation_messages,
      //show warnings in console
      silentTranslationWarn: false
    })

    Vue.filter('truncate', function (text, stop, clamp) {
        return text.slice(0, stop) + (stop < text.length ? clamp || '...' : '')
    });

    Vue.filter('kb', val => {
      return Math.floor(val/1024);  
    });

    Vue.filter('mb', val => {
      return (val / (1024*1024)).toFixed(2);
    });

    Vue.filter('kbmb', val => {
      if (val<1024*1024){
        return Math.floor(val/1024) + ' KB';  
      }

      return (val / (1024*1024)).toFixed(2) + ' MB';
    });

    const vuetify = new Vuetify({
            theme: {
            themes: {
                light: {
                    primary: '#526bc7',
                    "primary-dark": '#0c1a4d',
                    secondary: '#b0bec5',
                    accent: '#8c9eff',
                    error: '#b71c1c',
                    success: '#4caf50',
                    info: '#2196f3',
                    warning: '#ff9800',
                },
            },
            },
        })

    // Use GlobalLoginPlugin for session handling
    if (typeof GlobalLoginPlugin !== 'undefined') {
        Vue.use(GlobalLoginPlugin);
    }

    vue_app=new Vue({
      el: '#app',
      i18n,
      vuetify: vuetify,
      router:router,
      store,
      data:{          
          active_section:null,
          active_form_field:null,
          schema_validator: null,
          dataset_id:sid,
          dataset_idno:project_idno,
          dataset_type:project_type,
          //form_template: form_template,
          is_loading:false,
          is_dirty:false,//form data has been modified
          vuex_is_loaded:false,
          loading_status:null,
          form_errors:[],
          schema_errors:[],
          initiallyOpen: [],
          toggleTreeExpand: false,
          files: {
            html: 'mdi-language-html5',
            js: 'mdi-nodejs',
            json: 'mdi-code-json',
            md: 'mdi-language-markdown',
            pdf: 'mdi-file-pdf',
            png: 'mdi-file-image',
            txt: 'mdi-file-document-outline',
            xls: 'mdi-file-excel',
            folder:'mdi-folder-multiple',
            file:'mdi-file-document-outline',
            database:'mdi-folder-table',
            table:'mdi-table',
            datafile:'mdi-database',
            variable:'mdi-file-table-outline',
            resource: 'mdi-folder-text',
            'file-manager':'mdi-folder-network',
            chart: 'mdi-chart-box'
          },
        tree: [],
        items: [],
        tree_active_items:[],
        tree_search:'',
        open_before_search:null,
        login_dialog:false,
        export_json_dialog:false,
        base_url:CI.base_url,
        show_fields_mandatory:false,
        show_fields_recommended:false,
        show_fields_empty:false,
        show_fields_nonempty:false,
        show_fields_validation_errors:false,
        // schema core field mappings and icon loaded from API
        schema_core_fields: { idno:[], title:[] },
        schema_icon: null,

        apply_defaults_dialog:false,
        apply_defaults_dialog_key:0
      },
      created: async function(){
        await this.$store.dispatch('initData',{dataset_id:this.dataset_id});
        await this.$store.dispatch('initTreeItems');
        this.init_tree_data();
        await this.$store.dispatch('syncActiveNodeFromRoute', this.$route);
        this.$store.state.app_bootstrap_complete = true;

        let vm=this;

        window.addEventListener('beforeunload', function(event) {
          return vm.onWindowUnload(event);
        });
      }
      ,
      mounted: function(){
        let vm=this;
        // load core field mappings for current schema
        this.loadSchemaCoreMappings();
        axios.interceptors.response.use(
          function(resp) {            
            return resp;
          },
          function(error) {
            if (error.response.status==401){
              vm.login_dialog=true;
            }
            return Promise.reject(error);
          }
        );
      },
      computed:{
        ProjectIsLoading(){
          return this.$store.state.project_isloading;
        },
        hideProjectSaveOnRoute(){
          return this.$route.path.startsWith("/datafile/");
        },
        form_template(){
          return this.$store.state.formTemplate;
        },
        projectTemplateUID(){
            return this.$store.state.formTemplate.uid;
        },
        UserHasEditAccess(){
          return this.$store.state.user_has_edit_access && !this.$store.state.project_is_locked;
        },
        issuesFeatureEnabled(){
          return !(CI && CI.user_info && CI.user_info.issues_enabled === false);
        },
        translationsFeatureEnabled(){
          return typeof projectTranslationsUiEnabled === 'function'
            && projectTranslationsUiEnabled(this.dataset_type || this.$store.state.project_type);
        },
        ProjectIsLocked(){
          return this.$store.state.project_is_locked;
        },
        ProjectVersionInfo(){
          return this.$store.state.project_version_info;
        },
        // field filters that are on, for the badge and the chips under the tree search
        TreeFilters(){
          const filters = [];
          if (this.show_fields_mandatory) { filters.push({ type: 'mandatory', label: this.$t('required') }); }
          if (this.show_fields_recommended) { filters.push({ type: 'recommended', label: this.$t('recommended') }); }
          if (this.show_fields_empty) { filters.push({ type: 'empty', label: this.$t('empty') }); }
          return filters;
        },
        ProjectTypeLabel(){
          const type = this.dataset_type || this.$store.state.project_type || '';
          if (!type) {
            return '';
          }
          return this.tLabel(type, type.charAt(0).toUpperCase() + type.slice(1));
        },
        ProjectTemplateLabel(){
          const tpl = this.$store.state.formTemplate || {};
          if (!tpl.name) {
            return '';
          }
          return tpl.version ? tpl.name + ' ' + tpl.version : tpl.name;
        },
        Title(){          
          const paths = this.schema_core_fields.title || [];
          if (Array.isArray(paths) && paths.length > 0){
            for (let path of paths) {
              if (path && typeof path === 'string') {
                const dotPath = path.startsWith('/') ? path.substring(1).replace(/\//g, '.') : path;
                const value = _.get(this.ProjectMetadata, dotPath);
                if (value !== null && value !== undefined && value !== '') {
                  return value;
                }
              }
            }
          }
          const storedTitle = this.$store.state.project_info && this.$store.state.project_info.title;
          if (storedTitle) {
            return storedTitle;
          }
          return (this.$te && this.$te('untitled')) ? this.$t('untitled') : 'Untitled';

        },
        StudyIDNO(){          
          const paths = this.schema_core_fields.idno || [];
          if (Array.isArray(paths) && paths.length > 0){
            for (let path of paths) {
              if (path && typeof path === 'string') {
                const dotPath = path.startsWith('/') ? path.substring(1).replace(/\//g, '.') : path;
                const value = _.get(this.ProjectMetadata, dotPath);
                if (value !== null && value !== undefined && value !== '') {
                  return value;
                }
              }
            }
          }
          return (this.$store.state.project_info && this.$store.state.project_info.idno) || '';
        },
        ProjectMetadata(){
          return this.$store.state.formData;
        },
        ExternalResources()
        {
          return this.$store.state.external_resources;
        },
        DataFiles(){
          return this.$store.state.data_files;
        },
        IndicatorDataFile(){
          // Get the single datafile for indicator project (file_id: INDICATOR_DATA)
          const dataFiles = this.$store.state.data_files;
          if (!dataFiles || dataFiles.length === 0) {
            return null;
          }
          // Try to find by fixed file_id first
          const file = dataFiles.find(f => f.file_id === 'INDICATOR_DATA');
          if (file) {
            return file;
          }
          // Fallback: return first file (for migration)
          return dataFiles.length > 0 ? dataFiles[0] : null;
        },
        MetadataTypes(){
          return this.$store.state.metadata_types;
        },
        MetadataTypesTreeNodes(){
          
          let metadata_types=this.MetadataTypes;
          if (metadata_types.length==0){
            return [];
          }

          let metadata_types_nodes=[];

          i=0;
          for (let metadata_type of metadata_types) {
            if (!metadata_type.is_active){
              continue;
            }
            metadata_types_nodes.push(
              {
                title: metadata_type.name,
                type:'metadata-type',
                index:metadata_type.id,
                file: 'file',
                key:'metadata-types/'+metadata_type.id,
                metadata_type:  metadata_type
              }
            );
            i++;
          }
          return metadata_types_nodes;
        },
        DataFilesTreeNodes(){
          if (this.DataFiles.length==0){
            return [];
          }

          let datafiles_nodes=[];

          i=0;
          for (let file of this.DataFiles) {
            datafiles_nodes.push(
              {
                title: file.file_name,
                type:'datafile',
                index:i,
                key:'datafile/'+file.file_id,
                file: 'datafile',
                datafile:  file,
                items:[{
                    title:this.$t('variables'),
                    type: 'variables',
                    file: 'variable',
                    datafile: file,
                    key:'variables/'+file.file_id
                },
                {
                    title:this.$t('data'),
                    type: 'variable_data',
                    file: 'table',
                    datafile: file,
                    key:'d'+i
                }]
              }
            );
            i++;
          }
          console.log("data file nodes:",datafiles_nodes);
          return datafiles_nodes;
        },
        VariableGroupsTreeNodes(){
          return [];          
        },
        ExternalResourcesTreeNodes(){
          return ResourceDctypeUtils.groupResourcesForTree(this.$store.state.external_resources);
        },
        TreeItems:
        {
            get(){
                return this.$store.state.treeItems;
            },
            set(val){
              return this.$store.state.treeItems=val;
            }
        },
        Items:function(){
          
          if (!this.tree_search || this.tree_search.length<1){
            return this.items; 
          }
            
          //keyword search
          let search_keywords=this.tree_search.toLowerCase().split(" ");
          let recursive_keyword_search=function(items){
            let filtered_items=[];
            for (let item of items){
                // Always include the home node in search results
                if (item.type === 'home') {
                  filtered_items.push(item);
                  continue;
                }
                
                if (item.items){
                  let children=recursive_keyword_search(item.items);
                  if (children.length>0){
                    item.items=children;
                    filtered_items.push(item);
                  }
                }else{
                  
                  let item_title=item.title.toLowerCase();
                  let item_key=item.key.toLowerCase();
                  let item_help_text='';

                  if (item.help_text){
                    item_help_text=item.help_text.toLowerCase();
                  }
                  
                  let found=false;
                  for (let keyword of search_keywords){
                    if (item_title.includes(keyword) 
                        || item_key.includes(keyword) 
                        || item_help_text.includes(keyword) 
                      ){
                      found=true;                        
                    }else{
                      found=false;
                      break;
                    }
                  }

                  if (found){
                    filtered_items.push(item);
                  }

                }
            }
            return filtered_items;
          }

          return recursive_keyword_search(JSON.parse(JSON.stringify(this.items)));
        },
        GeospatialFeatures(){
          if (this.dataset_type!='geospatial'){
            return [];
          }

          let features = this.$store.state.geospatial_features;
          let feature_list=[];
          /*let feature_list = [
            {
              title: this.$t('Description'),
              type:'geospatial-feature-description',
              key:'feature-catalogue/description',
              file:'database'
            }
          ];*/

          // Create features array for the features parent node
          let features_array = [];
          if (features && features.length > 0){
            for (let feature of features){
              features_array.push({
                title: feature.name || feature.file_name || this.$t('unnamed_feature'),
                type:'geospatial-feature',
                key:'feature-catalogue/features/'+feature.id,
                file:'datafile',
                feature:feature,
                items:[{
                      title:this.$t('characteristics'),
                      type: 'geospatial-feature-characteristics',
                      file: 'variable',                    
                      key:'feature-catalogue/features/'+feature.id+'/characteristics',
                      feature:feature,
                  }]
              });
            }
          }

          feature_list.push({
            title: this.$t('features'),
            type:'geospatial-features-list',
            key:'feature-catalogue/features',
            file:'database',
            items: features_array
          });

          return feature_list;
        }
      },      
      watch: {
        // while searching, open every group that has matches; put the previous state back when cleared
        tree_search: function(val, oldVal) {
          const searching = !!(val && val.length);
          const wasSearching = !!(oldVal && oldVal.length);
          if (searching && !wasSearching) {
            this.open_before_search = this.initiallyOpen.slice();
          }
          if (searching) {
            const keys = [];
            const collect = function(items) {
              (items || []).forEach(function(item) {
                if (item.items && item.items.length) {
                  keys.push(item.key);
                  collect(item.items);
                }
              });
            };
            collect(this.Items);
            this.initiallyOpen = keys;
          } else if (wasSearching) {
            this.initiallyOpen = this.open_before_search || [];
            this.open_before_search = null;
          }
        },
        '$store.state.formTemplate': function() {
            this.init_tree_data();
        },
        '$store.state.data_files': function() {
            this.update_tree();
        },
        '$store.state.external_resources': function() {
            this.update_tree();
        },
        '$store.state.geospatial_features': function() {
            this.update_tree();
        },
        '$store.state.metadata_types': function(newVal, oldVal) {
            this.init_tree_data();
        },
        $route(to, from) {
          this.setTreeActiveNode(to.path);
          if (to.path.startsWith('/study/')) {
            this.$store.dispatch('syncActiveNodeFromRoute', to);
          }
        },
        ProjectMetadata: 
        {
            deep:true,
            handler(val, oldVal){
              

              if (JSON.stringify(oldVal) == '{}') {
                this.is_dirty=false;
                return;
              }
              /*else if (JSON.stringify(val) == JSON.stringify(oldVal)){
                this.is_dirty=false;
                return;
              }*/
              
              //this.saveProjectDebounce(val);              
                this.is_dirty=true;
            }
        }
      },
      methods:{
        projectEditorTemplateRoot: function() {
          if (typeof EditorProjectModulesUtil === 'undefined') {
            return null;
          }
          return EditorProjectModulesUtil.getTemplateRootFromFormTemplate(this.$store.state.formTemplate);
        },
        isProjectModuleVisible: function(moduleId) {
          if (typeof EditorProjectModulesUtil === 'undefined') {
            return true;
          }
          return EditorProjectModulesUtil.isModuleVisible(this.projectEditorTemplateRoot(), moduleId);
        },
        loadSchemaCoreMappings: function(){
          if (!this.dataset_type){
            this.schema_core_fields = { idno:[], title:[] };
            this.schema_icon = null;
            return;
          }
          const url = CI.site_url.replace(/\/?$/, '/') + 'api/schemas/detail/' + encodeURIComponent(this.dataset_type);
          axios.get(url)
            .then((resp)=>{
              const schema = resp.data && resp.data.schema ? resp.data.schema : null;
              const options = schema && schema.metadata_options ? schema.metadata_options : {};
              // Prefer server-resolved paths (registry + built-in defaults) so the
              // header matches what the save path stores in the title column
              const core = (schema && schema.effective_core_fields) || options.core_fields || {};
              // Support both string and array formats - normalize to arrays
              const normalizeField = (field) => {
                if (!field) return [];
                if (Array.isArray(field)) {
                  // Filter out empty strings and return array
                  return field.filter(p => p && p.trim() !== '');
                }
                // Convert string to array
                if (typeof field === 'string' && field.trim() !== '') {
                  return [field];
                }
                return [];
              };
              this.schema_core_fields = {
                idno: normalizeField(core.idno || ''),
                title: normalizeField(core.title || '')
              };
              this.schema_icon = (schema && (schema.icon_full_url || schema.icon_url)) ? (schema.icon_full_url || schema.icon_url) : null;
            })
            .catch(()=>{
              this.schema_core_fields = { idno:[], title:[] };
              this.schema_icon = null;
            });
        },
        // Translated label, or the fallback when the key is missing from the language files
        tLabel: function(key, fallback){
          return (this.$te && this.$te(key)) ? this.$t(key) : fallback;
        },
        copyIdno: function(){
          const idno = this.StudyIDNO;
          if (!idno || !navigator.clipboard) {
            return;
          }
          navigator.clipboard.writeText(idno).then(() => {
            EventBus.$emit('onSuccess', this.tLabel('copied', 'Copied') + ': ' + idno);
          }).catch(() => {
            EventBus.$emit('onFail', this.tLabel('copy_failed', 'Could not copy'));
          });
        },
        templateApplyDefaults: function(){
            this.apply_defaults_dialog_key+=1;
            this.apply_defaults_dialog=true;
        },
        onLinkClick: function(link){
            window.open(link, '_blank');
        },
        onRouterLinkClick: function(link){
            router.push(link);
        },
        onWindowUnload: function(event){

          if (this.UserHasEditAccess==false){
            return null;
          }

          if (!this.is_dirty){
            return null;
          }

          let message=this.$t('unsaved_changes');

          event.returnValue = message;
          return message;
        },
        getNodeKeyFromPath: function(path)
        {
          path=path.substr(0,1)=="/" ? path.substr(1,path.length) : path;
          let path_arr=path.split("/");

          if (path_arr.length>1 && path_arr[0]=='study'){
            return path_arr[1];
          }else{
            return '';
          }          
        },
        getTreeNestedPath: function(arr,name)
        {
            let vm=this;
            for(let item of arr){
                if(item.key===name) return `/${name}`;
                if(item.items) {
                    const child = vm.getTreeNestedPath(item.items, name);
                    if(child) return `/${item.key}${child}`
                }
            }
        },
        applyExternalResourcesTreeState: function(path) {
          if (!this.initiallyOpen.includes('external-resources')) {
            this.initiallyOpen.push('external-resources');
          }

          const resourceMatch = path.match(/^\/external-resources\/(\d+)\/?$/);
          if (resourceMatch) {
            const resource = ResourceDctypeUtils.findResourceById(this.ExternalResources, resourceMatch[1]);
            if (resource) {
              const groupKey = ResourceDctypeUtils.dctypeGroupKey(ResourceDctypeUtils.dctypeCode(resource.dctype));
              if (!this.initiallyOpen.includes(groupKey)) {
                this.initiallyOpen.push(groupKey);
              }
              this.tree_active_items = ['resource-' + resource.id];
              return;
            }
          }

          this.tree_active_items = ['external-resources'];
        },
        setTreeActiveNode: function(path)
        {
          console.log("setTreeActiveNode called with path:", path);
          this.tree_active_items=[];
          let path_arr=path.split("/");

          if (path.startsWith('/external-resources')) {
            this.applyExternalResourcesTreeState(path);
            return;
          }

          this.tree_active_items.push(path);

          //expand datafile
          if(path.startsWith("/datafile/")){
            this.initiallyOpen.push("datafiles");
            this.initiallyOpen.push("datafile/"+path_arr[2]); // path_arr[2] is the file_id
          }
          else if(path.startsWith("/variables/")){
            this.initiallyOpen.push("datafiles");
            this.initiallyOpen.push("datafile/"+path_arr[2]); // path_arr[2] is the file_id
          }
          else if(path.startsWith("/data-explorer/")){
            this.initiallyOpen.push("datafiles");
            this.initiallyOpen.push("datafile/"+path_arr[2]); // path_arr[2] is the file_id
          }
          
          // Handle geospatial features
          if (path.startsWith("/geospatial-features")) {
            console.log("Handling geospatial features route:", path);
            
            // Always expand the feature-catalogue parent node
            if (!this.initiallyOpen.includes("feature-catalogue")) {
              this.initiallyOpen.push("feature-catalogue");
            }
            
            // Handle description route
            if (path.includes("/description")) {
              console.log("Setting active node to: feature-catalogue/description");
              this.tree_active_items = ["feature-catalogue/description"];
            }
            // Handle different geospatial feature routes
            else if (path.includes("/edit/") || path.includes("/characteristics") || path.includes("/data")) {
              // Extract feature ID from path
              const pathParts = path.split("/");
              let featureId = pathParts[pathParts.length - 1];
              
              // For characteristics route, the ID is in the path before /characteristics
              if (path.includes("/characteristics")) {
                featureId = pathParts[pathParts.length - 2];
              }
              
              const featureNodeKey = "feature-catalogue/features/" + featureId;
              
              console.log("Setting active node to:", featureNodeKey);
              
              // Expand the features parent node
              if (!this.initiallyOpen.includes("feature-catalogue/features")) {
                this.initiallyOpen.push("feature-catalogue/features");
              }
              
              // Expand the specific feature node to show its children
              if (!this.initiallyOpen.includes(featureNodeKey)) {
                this.initiallyOpen.push(featureNodeKey);
              }
              
              // For characteristics route, set active to the characteristics node
              if (path.includes("/characteristics")) {
                this.tree_active_items = [featureNodeKey + "/characteristics"];
              } else {
                // Set active node to the specific feature
                this.tree_active_items = [featureNodeKey];
              }
            } else {
              console.log("Setting active node to: feature-catalogue");
              // Just the main feature catalogue page
              this.tree_active_items = ["feature-catalogue"];
            }
            console.log("Final tree_active_items:", this.tree_active_items);
            console.log("Final initiallyOpen:", this.initiallyOpen);
            return;
          }

          if (path==""){
            this.tree_active_items.push("home");
          }else{
            this.initiallyOpen.push(path);
          }          
        },
        filter_tree_items: function(items)
        {
          if (items.items){
            items=this.filter_tree_items(items);
          }

          return items.filter(item => item.is_custom!==true);
        },
        filter_empty_items: function(items)
        {
          if (items.items){
            items=this.filter_empty_items(items);
          }

          return items.filter(item => item.type=='section' || item.key=='doc_description');
        },
        filterRecursiveSearch: function(items,filter_type='')
        {
          let vm=this;
          let filtered_items=[];
          for (let item of items){

            if (item.items){              
                let filtered_children=vm.filterRecursiveSearch(item.items,filter_type);

                if (item.is_custom){
                  continue;              
                }

                if (filtered_children.length>0){
                  item.items=filtered_children;
                  filtered_items.push(item);
                }
            }else{
                if(!item.is_custom){
                    //show mandatory fields only
                    if (filter_type=='mandatory' && this.show_fields_mandatory==true && item.is_required){
                      filtered_items.push(item);
                    }

                    //show recommended fields only [recommended + mandatory]
                    else if (filter_type=='recommended' && this.show_fields_recommended==true && (item.is_recommended || item.is_required)){
                      filtered_items.push(item);
                    }

                    //show empty fields only
                    else if (filter_type=='empty' && this.show_fields_empty==true){
                      let field_value=this.getFieldValueByPath(item.key);
                      if (_.isEmpty(field_value)){
                        filtered_items.push(item);
                      }
                    }
                    else if (filter_type=='nonempty' && this.show_fields_nonempty==true){
                      let field_value=this.getFieldValueByPath(item.key);
                      if (field_value){
                        filtered_items.push(item);
                      }
                    }

                    else if (filter_type==''){
                      filtered_items.push(item);
                    }
                }
            }
          }

          return filtered_items;
        },
        getFieldValueByPath: function(path)
        {
          return _.get(this.ProjectMetadata,path);
        },
        toggleTree: function()
        {
          this.toggleTreeExpand=!this.toggleTreeExpand;
          if (!this.toggleTreeExpand){
            this.initiallyOpen=[];
          }else{
            for(let item of this.items){
              this.initiallyOpen.push(item.key);
            }
          }
        },        
        toggleFields: function(field_type)
        {
          if (field_type=='mandatory'){
            this.show_fields_mandatory=!this.show_fields_mandatory;
          }
          if (field_type=='recommended'){
            this.show_fields_recommended=!this.show_fields_recommended;
          }
          if (field_type=='empty'){
            this.show_fields_empty=!this.show_fields_empty;
            this.show_fields_nonempty=false;
          }
          if (field_type=='nonempty'){
            this.show_fields_nonempty=!this.show_fields_nonempty;
            this.show_fields_empty=false;
          }
          // apply in place: stay on the current page
          this.init_tree_data();
        },
        clearTreeFilters: function()
        {
          this.show_fields_mandatory=false;
          this.show_fields_recommended=false;
          this.show_fields_empty=false;
          this.show_fields_nonempty=false;
          this.init_tree_data();
        },
        cloneObject: function(obj)
        {
          return JSON.parse(JSON.stringify(obj));
        },
        //function to move item to the end of the array
        move_item_to_end: function(arr, item_key) {          
          let _index=_.findIndex(arr, {key: item_key});

          if (_index>=0){
            let _item=arr[_index];
            arr.splice(_index,1);
            arr.push(_item);
          }
        },
        init_tree_data: function() {
          this.items=[];
          let tree_data=[];

          if (this.$store.state.template_structure_valid
              && this.form_template && this.form_template.template
              && Array.isArray(this.form_template.template.items)) {
            tree_data=this.filterRecursiveSearch(this.cloneObject(this.form_template.template.items),'');

            if (this.show_fields_recommended){
              tree_data=this.filterRecursiveSearch(tree_data,'recommended');
            }
            if (this.show_fields_mandatory && this.show_fields_recommended==false){
              tree_data=this.filterRecursiveSearch(tree_data,'mandatory');
            }
            
            if (this.show_fields_empty){
              tree_data=this.filterRecursiveSearch(tree_data,'empty');
            }
            if (this.show_fields_nonempty){
              tree_data=this.filterRecursiveSearch(tree_data,'nonempty');
            }
          }

          tree_data.unshift({
              title: this.$t('home'),
              type:'home',
              file: 'database',
              key: 'home',
              "items":[
                {
                title: this.$t('preview'),
                type:'preview',
                file: 'txt',
                key: 'page-preview'
                }
              ]
            });

          if (!this.$store.state.template_structure_valid) {
            this.initiallyOpen=['home'];
            this.tree_active_items=['home'];
            this.items=tree_data;
            return;
          }

          if (this.dataset_type=='survey' || this.dataset_type=='microdata'){
            tree_data.push({
              title: this.$t('data-files'),
              type:'datafiles',
              file: 'database',
              key: 'datafiles',
              items:this.DataFilesTreeNodes
            });

            tree_data.push({
              title: this.$t('variable-groups'),
              type:'variable-groups',
              file: 'database',
              key: 'variable-groups',
              items:this.VariableGroupsTreeNodes
            });
          }

          if (this.dataset_type=='geospatial'){
            if (this.isProjectModuleVisible('feature_catalogue')) {
              tree_data.push({
                title: this.$t('feature_catalogue'),
                type: 'geospatial-features',
                file: 'database',
                key:'feature-catalogue',
                items:this.GeospatialFeatures
              });
            }

            if (this.isProjectModuleVisible('geospatial_gallery')) {
              tree_data.push({
                title: this.$t('image_gallery'),
                type: 'geospatial-gallery',
                file: 'database',
                key:'geospatial-gallery'
              });
            }
          }

          if (this.dataset_type=='indicator' || this.dataset_type=='timeseries'){
            tree_data.push({
              title: this.$t('data_structure_definition'),
              type: 'indicator-dsd-container',
              file: 'database',
              key:'indicator-dsd-container',
              items:[
                {
                  title: this.$t('indicator_data') || 'Data',
                  type: 'data-preview',
                  file: 'txt',
                  key:'data-preview',
                  datafile: this.IndicatorDataFile
                },
                {
                  title: this.$t('chart_visualization'),
                  type: 'indicator-dsd-chart',
                  file: 'chart',
                  key:'indicator-dsd-chart'
                },
                {
                  title: this.$t('indicator_notes') || 'Notes',
                  type: 'indicator-notes',
                  file: 'txt',
                  key:'indicator-notes'
                }
              ]
            });
          }
          
          tree_data.push({
              title: this.$t('external-resources'),
              type: 'resources',
              file: 'resource',
              key:'external-resources',
              items:this.ExternalResourcesTreeNodes
          });

          //move tags after datafiles
          this.move_item_to_end(tree_data, 'tags_container');

          //move dataCite at the end
          this.move_item_to_end(tree_data, 'datacite_container');

          //move provenance at the end
          this.move_item_to_end(tree_data, 'provenance_container');

          /*tree_data.push({
              title: this.$t('File manager'),
              type: 'files',
              file: 'file-manager',
              key:'files'
          });
          */

          if (this.MetadataTypesTreeNodes.length>0){
            //metadata types
            tree_data.push({
                title: this.$t('Administrative metadata'),
                type: 'metadata-types',
                file: 'database',
                key:'metadata-types',
                items:this.MetadataTypesTreeNodes
            });
        }          

          this.items=tree_data;
          if (this.$route.path.startsWith("/datafile/")){
            this.setTreeActiveNode(this.$route.path);
          }
          else if (this.$route.path.startsWith("/variables/")){
            this.setTreeActiveNode(this.$route.path);
          }
          else if (this.$route.path.startsWith("/data-explorer/")){
            // For indicators, set active node to data-preview
            if (this.dataset_type=='indicator' || this.dataset_type=='timeseries'){
              this.initiallyOpen.push("indicator-dsd-container");
              this.setTreeActiveNode("data-preview");
            } else {
              this.setTreeActiveNode(this.$route.path);
            }
          }
          else if (this.$route.path.startsWith("/external-resources")){
            this.applyExternalResourcesTreeState(this.$route.path);
          }
          else if (this.$route.path.startsWith("/geospatial-features")){
            // Handle geospatial features initialization on page load
            this.setTreeActiveNode(this.$route.path);
          }
          else if (this.$route.path.startsWith("/indicator-notes")){
            this.initiallyOpen.push("indicator-dsd-container");
            this.setTreeActiveNode("indicator-notes");
          }
          else if (this.$route.path.startsWith("/indicator-dsd")){
            this.initiallyOpen.push("indicator-dsd-container");
            if (this.$route.path.startsWith("/indicator-dsd-chart")){
              this.setTreeActiveNode("indicator-dsd-chart");
            } else {
              this.setTreeActiveNode("indicator-dsd-container");
            }
          }
          else{
            let active_node_name=this.$route.path;
            active_node_name=active_node_name.slice(active_node_name.lastIndexOf("/")+1);

            if (active_node_name){
              let node_paths= this.getTreeNestedPath(this.items,active_node_name);
              
              if (node_paths){
                this.initiallyOpen=node_paths.split("/");
                this.setTreeActiveNode(active_node_name);
              }
            }
          }
          
        },
        update_tree: function()
        {
          if (this.items.length<1){
            return;
          }

          let metadataTypesNodeFound = false;

          k=0;
          for(k=0;k<=this.items.length;k++){            
            
            if (!this.items[k]){
              continue;
            }

            if (this.items[k]["key"]=="datafiles"){
              this.items[k]["items"]=this.DataFilesTreeNodes
            }

            if (this.items[k]["key"]=="external-resources"){
              this.items[k]["items"]=this.ExternalResourcesTreeNodes;
            }

            if (this.items[k]["key"]=="feature-catalogue"){
              this.items[k]["items"]=this.GeospatialFeatures;
            }

            if (this.items[k]["key"]=="metadata-types"){
              metadataTypesNodeFound = true;
              this.items[k]["items"]=this.MetadataTypesTreeNodes;
            }

            if (this.items[k]["key"]==="indicator-dsd-container" && this.items[k]["items"]) {
              const sub = this.items[k]["items"];
              for (let j = 0; j < sub.length; j++) {
                if (sub[j] && sub[j].type === 'data-preview') {
                  sub[j].datafile = this.IndicatorDataFile;
                  break;
                }
              }
            }
            
          }
          // add admin metadata to tree
          if (!metadataTypesNodeFound && this.MetadataTypesTreeNodes.length > 0) {
            this.items.push({
              title: this.$t('Administrative metadata'),
              type: 'metadata-types',
              file: 'database',
              key:'metadata-types',
              items:this.MetadataTypesTreeNodes
            });
          }
        },        
        templateToTree: function (){
          window.template=this.form_template;
        },
        treeOnUpdate: function(node_key)
        {
          //console.log("clicked on",node_key);
        },
        treeClick: function (node){
          store.commit('tree_active_node_data',node);

          //expand tree node          
          this.initiallyOpen.push(node.key);

          if (node.type=='home'){
            router.push('/');
            return;
          }

          if (node.type=='datafile'){
            router.push('/datafile/'+node.datafile.file_id);
            return;
          }

          if (node.type=='datafiles'){
            router.push('/datafiles');
            return;
          }

          if (node.type=='variables'){
            router.push('/variables/'+ node.datafile.file_id);
            return;
          }

          if (node.type=='variable-groups'){
            router.push('/variable-groups');
            return;
          }

          if (node.type=='variable_data'){
            router.push('/data-explorer/'+ node.datafile.file_id);
            return;
          }
          

          if (node.type=='resources'){
            router.push('/external-resources');
            return;
          }

          if (node.type=='resource-dctype-group'){
            return;
          }

          if (node.type=='metadata-types'){
            router.push('/metadata-types');
            return;
          }

          if (node.type=='metadata-type'){
            router.push('/metadata-types/'+node.metadata_type.uid);
            return;
          }

          if (node.type=='files'){
            router.push('/files');
            return;
          }

          if (node.type=='geospatial-features'){
            // Feature catalogue node - show description preview
            router.push('/geospatial-features/description');
            return;
          }

          if (node.type=='geospatial-feature-description'){
            router.push('/geospatial-features/description');
            return;
          }

          if (node.type=='geospatial-features-list'){
            // Features parent node - show list of features
            router.push('/geospatial-features');
            return;
          }

          if (node.type=='geospatial-gallery'){
            router.push('/geospatial-gallery');
            return;
          }

          if (node.type=='indicator-dsd-container'){
            router.push('/indicator-dsd-overview');
            return;
          }

          if (node.type=='indicator-dsd-chart'){
            router.push('/indicator-dsd-chart');
            return;
          }

          if (node.type=='indicator-notes'){
            router.push('/indicator-notes');
            return;
          }

          if (node.type=='data-preview'){            
            const fileId = (node.datafile && node.datafile.file_id) ? node.datafile.file_id : 'INDICATOR_DATA';
            router.push('/data-explorer/' + fileId);
            return;
          }

          if (node.type=='geospatial-feature'){
            router.push('/geospatial-features/'+node.feature.id);
            return;
          }

          if (node.type=='geospatial-feature-characteristics'){
            router.push('/geospatial-features/'+node.feature.id+'/characteristics');
            return;
          }

          if (node.type=='geospatial-feature-data'){
            router.push('/geospatial-features/'+node.feature.id+'/data');
            return;
          }

          if (node.type=='resource'){
            router.push('/external-resources/'+node.index);
            return;
          }

          if (node.type=='feature-attribute'){
            router.push('/geospatial-feature/'+node.feature.typeName);
            return;
          }

          if (node.type=='preview'){
            router.push('/page-preview/');
            return;
          }

          if (node.type=='geospatial-gallery'){
            router.push('/geospatial-gallery');
            return;
          }

          router.push('/study/'+node.key);
        },
        cancelProject: function(){
          if (this.is_dirty){
            if (!confirm(this.$t('Do you want to discard changes?'))){
              return;
            }
          }          
          this.$store.dispatch('initData',{dataset_id:this.dataset_id}).then(()=>{
            this.is_dirty=false;
          });          
        },
        saveProjectDebounce: _.debounce(function(data) {
            this.saveProject(data);
        }, 500),
        saveProject: function(){          
          vm=this;
          let url=CI.base_url + '/api/editor/update/'+vm.dataset_type+'/' + vm.dataset_id;
          
          form_data=JSON.parse(JSON.stringify(vm.ProjectMetadata));
          this.$refs.form.validateWithInfo().then(({ isValid, errors, $refs })=> {
              console.log("validation errors",errors);
              vm.form_errors=Object.values(errors).flat();
              //if (vm.form_errors=='' || vm.form_errors.length==0){
              //}                    
          });
                  
          vm.removeEmpty(form_data);

          /*
          validation_result=this.validateData(form_data);
          console.log("validation result",validation_result);

          //remove additionalProperties not supported by schema
          validation_errors=[];
          if(validation_result!==true){
              for (let i = 0; i < validation_result.length; i++) {
                  if (validation_result[i]['keyword'] == "additionalProperties"){
                      elem_path=validation_result[i].dataPath + '.' + validation_result[i].params.additionalProperty
                      if(elem_path[0]=='.'){
                          elem_path=elem_path.substring(1);
                      }
                      _.unset(form_data, elem_path);
                  }else{
                      validation_errors.push( validation_result[i]);
                  }                            
              }                        
          }

          if (validation_errors.length>0){   
              vm.schema_errors=validation_errors;    
              return false;
          }*/

          /*if (vm.form_errors=='' || vm.form_errors.length==0){
            alert("validation successful");
          }
          else{
            alert("validation failed");
            return;
          }*/
          /*if (!vm.project_sid){
              vm.removeEmpty(form_data);
              console.log(form_data);
          }*/

          axios.post(url, 
              form_data
          )
          .then(function (response) {
              vm.schema_errors=[];
              vm.is_dirty=false;
          })
          .catch(function (error) {
              console.log("data-errors",error);
              vm.schema_errors=error.response.data.errors;

              let error_message='';
              if (error.response.data.message){
                error_message=error.response.data.message;
              }

              alert("Error saving project: " + error_message);
          });
      },
      removeEmpty: function (obj) {
          const vm=this;
          if (obj === null || typeof obj !== 'object') { return; }
          try {
            Object.keys(obj).forEach(function(key){
              const value=obj[key];
              if (value === "" || value === null || (Array.isArray(value) && value.length === 0) ){
                  delete obj[key];
              } else if (JSON.stringify(value) == '[{}]' || JSON.stringify(value) == '[[]]'){
                  delete obj[key];
              } else if (Object.prototype.toString.call(value) === '[object Object]') {
                  vm.removeEmpty(value);
              } else if (Array.isArray(value)) {
                  value.forEach(function (v) { vm.removeEmpty(v); });
              }
            });
          }catch (error) {
            console.error(error);
          }
      }
    }
    })

    Vue.component('VueJsonPretty', VueJsonPretty.default);
  </script>

  <script>
    function resize_variable_list(){
        const pane=document.querySelector(".pane-main-content");
        if (!pane){
          return;
        }
        const style=window.getComputedStyle(pane);
        const contentHeight=pane.clientHeight - parseFloat(style.paddingTop || 0) - parseFloat(style.paddingBottom || 0);
        document.querySelectorAll(".variable-list-component").forEach(function(el){
          el.style.height=(contentHeight-45)+"px";
        });
      }

    window.addEventListener("resize", resize_variable_list);
    resize_variable_list();
  </script>

  <?php $this->load->view('common/analytics'); ?>
</body>
</html>
