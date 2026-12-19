/// publish project options
Vue.component('publish-options', {
    props: {
        value: {},
        embedded: {
            type: Boolean,
            default: false,
        },
        publicationId: {
            type: [Number, String],
            default: 0,
        },
    },
    data: function () {    
        return {
            field_data: this.value,
            project_info: {},//study_metadata_idno
            resources_selected:[],
            resources_overwrite:"yes",
            delete_nada_resources_before_publish:false,
            publish_selection_snapshot:null,
            publish_metadata:true,
            dialog_process:false,
            publish_thumbnail:true,
            publish_resources:true,
            publish_dsd:true,
            dsd_overwrite:false,
            indicator_publish_defaults_key:null,
            publish_indicator_data:true,
            publish_indicator_notes:false,
            indicator_publish:null,
            nada_version:null,
            nada_resumable_uploads:false,
            catalog_connections:[],
            panels: [1, 2],
            catalog:false,
            publish_options:{
                "overwrite": {
                    "title":this.$t("overwrite_if_already_exists"),
                    "value":"no",
                    "type":"text",
                    "enum": {
                        "yes":this.$t("yes"),
                        "no":this.$t("no")
                    }                    
                },
                "published":
                {
                    "title":this.$t("publish"),
                    "value":0,
                    "type":"text",
                    "enum":{
                        "0": this.$t("draft"),
                        "1": this.$t("publish")
                    }
                },
                "access_policy":{
                    "title":this.$t("data_access"),
                    "value":"data_na",
                    "type":"text",
                    "custom":true,
                    "enum":{
                        "direct": this.$t("direct_access"),
                        "public": this.$t("public_use_files"),
                        "licensed": this.$t("licensed_data_files"),
                        "remote": this.$t("data_available_from_external_repository"),
                        "enclave": this.$t("data_accessible_only_in_data_enclave"),
                        "": this.$t("data_not_available"),
                        "open": this.$t("open_access")
                    }
                },
                "data_remote_url":{
                    "custom":true,
                    "title":this.$t("data_access_link"),
                    "value":'',
                    "type":"text"
                },
                "repositoryid":{
                    "custom":true,
                    "title":this.$t("collection"),
                    "value":'',
                    "type":"text"
                },
            },            
            
            file:'',
            update_status:'',
            publish_processing_message:'',
            publish_progress_percent:null,
            publish_upload_detail:null,
            publish_file_upload_active:false,
            publish_cancel_requested:false,
            publish_was_cancelled:false,
            activeUploadCancel:null,
            is_publishing:false,
            is_publishing_completed:false,
            project_export_status:'',
            collections_codes:[],
            collections_linked:[],
            data_access_list:[],
            study_info: null,
            publish_responses:{},//all publish responses
            microdata_status: null,
            publicationPrefill: null,
            publicationPrefillCatalogApplied: false,
            publicationPrefillRunId: 0,
        }
    },
    mounted: function(){
        var vm = this;
        vm.loadCatalogConnections();
        vm.getProjectBasicInfo();
        vm.loadMicrodataStatus();
        vm.refreshIndicatorPublishLocal();
        var runPrefill = function () {
            vm.schedulePublicationPrefill();
        };
        if (vm.$router && typeof vm.$router.onReady === 'function') {
            vm.$router.onReady(runPrefill);
        } else {
            vm.$nextTick(runPrefill);
        }
        vm.$nextTick(function () {
            vm.panels = vm.getDefaultExpandedPanels();
            vm.applyPublishOptionDefaults();
        });
    },
    methods:{
        getExternalResourcesPanelIndex: function() {
            return this.isIndicatorProject ? 3 : 2;
        },
        getDefaultExpandedPanels: function() {
            var externalPanel = this.getExternalResourcesPanelIndex();
            if (this.isIndicatorProject) {
                return [1, 2, externalPanel];
            }
            return [1, externalPanel];
        },
        applyPublishOptionDefaults: function() {
            this.publish_metadata = true;
            this.publish_thumbnail = this.hasProjectThumbnail;
            this.resources_overwrite = 'yes';

            var resources = this.ExternalResources;
            if (!resources || resources.length === 0) {
                this.publish_resources = false;
                this.resources_selected = [];
            } else {
                this.publish_resources = true;
                var selected = [];
                for (var i = 0; i < resources.length; i++) {
                    selected.push(i);
                }
                this.resources_selected = selected;
            }

            if (!this.isIndicatorProject) {
                this.publish_dsd = false;
                this.publish_indicator_data = false;
                this.publish_indicator_notes = false;
                this.dsd_overwrite = false;
                return;
            }

            if (!this.indicator_publish || !this.indicator_publish.local) {
                this.publish_dsd = false;
                this.publish_indicator_data = false;
                this.publish_indicator_notes = false;
                this.dsd_overwrite = false;
                return;
            }

            var local = this.indicator_publish.local;
            var nadaDsd = this.indicator_publish.nada_dsd;
            var refIdno = local.data_structure_reference && local.data_structure_reference.idno
                ? String(local.data_structure_reference.idno)
                : '';
            var defaultsKey = String(this.catalog) + ':' + refIdno;
            var isNewContext = defaultsKey !== this.indicator_publish_defaults_key;

            this.publish_dsd = !!local.bound;
            this.publish_indicator_data = !!local.has_published_data
                && (this.studyExistsOnNada || this.publish_metadata);
            // On by default when the project has notes; with none, publishing would remove NADA's notes.
            this.publish_indicator_notes = this.localNotesCount > 0
                && (this.studyExistsOnNada || this.publish_metadata);

            if (isNewContext) {
                this.dsd_overwrite = !!(nadaDsd && nadaDsd.exists && nadaDsd.matches_local === false);
                this.indicator_publish_defaults_key = defaultsKey;
            }
        },
        getProjectBasicInfo: function(){
            let url=CI.site_url + '/api/editor/basic_info/'+this.ProjectID;
            let vm=this;

            axios.get(url)
            .then(function (response) {
                if (response.data.project){                    
                    vm.project_info=response.data.project;
                    vm.applyPublishOptionDefaults();
                }
                else{
                    alert(vm.$t("project_metadata_not_found"));
                    console.log("Project metadata not found", response);
                }
            })
            .catch(function (error) {
                alert(vm.$t("failed_to_load_project_metadata"));
                console.log(error);
            })
        },

        capturePublishSelectionSnapshot: function() {
            this.publish_selection_snapshot = {
                publish_metadata: this.publish_metadata === true,
                publish_thumbnail: this.publish_thumbnail === true,
                publish_resources: this.publish_resources === true,
                publish_dsd: !!this.publish_dsd,
                publish_indicator_data: !!this.publish_indicator_data,
                publish_indicator_notes: !!this.publish_indicator_notes,
                delete_nada_resources: !!this.delete_nada_resources_before_publish,
                is_indicator_project: !!this.isIndicatorProject,
                resources_selected_count: Array.isArray(this.resources_selected)
                    ? this.resources_selected.length
                    : 0,
            };
        },
        isPublishCancelled: function() {
            return this.publish_cancel_requested === true;
        },
        isUploadCancelledError: function(error) {
            if (!error) {
                return false;
            }
            if (error.name === 'UploadCancelledError') {
                return true;
            }
            if (typeof NadaPublishUploader !== 'undefined'
                && NadaPublishUploader.UploadCancelledError
                && error instanceof NadaPublishUploader.UploadCancelledError) {
                return true;
            }
            return false;
        },
        requestPublishCancel: async function() {
            if (!this.is_publishing || this.publish_cancel_requested) {
                return;
            }
            this.publish_cancel_requested = true;
            this.publish_processing_message = this.$t('cancelling_publish');
            if (typeof this.activeUploadCancel === 'function') {
                try {
                    await this.activeUploadCancel();
                } catch (error) {
                    console.log('upload cancel failed', error);
                }
            }
        },
        initPublishResponses: function(){
            this.publish_responses={
                "export":[],
                "metadata":{
                    "messages":[],
                    "errors":[],
                    "warnings":[],
                },
                "thumbnail":{
                    "messages":[],
                    "errors":[],
                },
                "external_resources":{
                    "messages":[],
                    "errors":[],
                    //"resource.id, resource_title",
                    //"error_response"
                },
                "dsd":{
                    "messages":[],
                    "errors":[],
                },
                "indicator_data":{
                    "messages":[],
                    "errors":[],
                },
                "indicator_notes":{
                    "messages":[],
                    "errors":[],
                }
            };
        },
        /**
         * Classify a string body from a failed HTTP response (JSON vs HTML vs plain text).
         */
        detectErrorBodyFormat: function (s) {
            if (typeof s !== 'string') {
                return 'text';
            }
            var t = s.trim();
            if (/^<!DOCTYPE/i.test(t) || /^<html/i.test(t)) {
                return 'html';
            }
            if (t.charAt(0) === '<' && t.indexOf('>') > 1) {
                return 'html';
            }
            if (t.charAt(0) === '{' || t.charAt(0) === '[') {
                try {
                    JSON.parse(t);
                    return 'json';
                } catch (e) {
                    return 'text';
                }
            }
            return 'text';
        },
        formatJsonForDisplay: function (obj) {
            try {
                return JSON.stringify(obj, null, 2);
            } catch (e) {
                return String(obj);
            }
        },
        catalogApiFailed: function (data) {
            if (!data || typeof data !== 'object') {
                return true;
            }
            if (data.status === 'failed' || data.status === 'error') {
                return true;
            }
            return false;
        },
        metadataPublishSucceeded: function (data) {
            if (!data || typeof data !== 'object') {
                return true;
            }
            if (data.status === 'failed' || data.status === 'error') {
                return false;
            }
            return true;
        },
        /**
         * When JSON create failed and NADA accepted DDI import, surface the JSON error.
         */
        buildDdiFallbackWarning: function (data) {
            if (!data || typeof data !== 'object') {
                return null;
            }
            var via = data._published_via || data.published_via;
            var warningPayload = data._json_publish_warning || data.json_publish_warning;
            if (via !== 'import_ddi' && !warningPayload) {
                return null;
            }
            var summary = this.$te('metadata_published_via_ddi_fallback')
                ? this.$t('metadata_published_via_ddi_fallback')
                : 'Published via DDI/XML because JSON publish failed. JSON may include fields not carried by DDI — review the catalog error below.';
            var out = {
                summary: summary,
                message: '',
                httpStatus: null,
                bodyFormat: null,
                nada: null,
                jsonDetail: null,
                rawBody: ''
            };
            if (!warningPayload || typeof warningPayload !== 'object') {
                return out;
            }
            out.message = typeof warningPayload.message === 'string' ? warningPayload.message : '';
            var details = warningPayload.details && typeof warningPayload.details === 'object'
                ? warningPayload.details
                : null;
            if (details) {
                out.nada = details;
                out.httpStatus = details.status != null ? details.status : null;
                out.bodyFormat = details.body_format || null;
                if (details.response_ != null) {
                    out.jsonDetail = details.response_;
                }
                if (details.raw_body) {
                    out.rawBody = details.raw_body;
                }
            }
            return out;
        },
        saveUnsavedProjectIfNeeded: async function () {
            var root = this.$root;
            if (!root || !root.is_dirty) {
                return true;
            }
            if (!confirm(this.$t('publish_save_before_confirm'))) {
                return false;
            }
            var form_data = JSON.parse(JSON.stringify(this.$store.state.formData));
            if (typeof root.removeEmpty === 'function') {
                root.removeEmpty(form_data);
            }
            var url = CI.base_url + '/api/editor/update/' + this.ProjectType + '/' + this.ProjectID;
            try {
                await axios.post(url, form_data);
                root.is_dirty = false;
                await this.getProjectBasicInfoAsync();
                return true;
            } catch (error) {
                alert(this.$t('publish_save_before_failed'));
                return false;
            }
        },
        getProjectBasicInfoAsync: function () {
            var vm = this;
            var url = CI.site_url + '/api/editor/basic_info/' + this.ProjectID;
            return axios.get(url).then(function (response) {
                if (response.data.project) {
                    vm.project_info = response.data.project;
                    vm.applyPublishOptionDefaults();
                }
            });
        },
        exportGet: async function (url, errorLabel) {
            try {
                await axios.get(url);
                return true;
            } catch (error) {
                var msg = errorLabel;
                if (error.response && error.response.data) {
                    var d = error.response.data;
                    if (typeof d.message === 'string' && d.message !== '') {
                        msg += ': ' + d.message;
                    } else if (typeof d === 'string') {
                        msg += ': ' + d;
                    }
                } else if (error.message) {
                    msg += ': ' + error.message;
                }
                this.publish_responses.export.push(msg);
                return false;
            }
        },
        /**
         * Normalize axios errors from /api/publish/* for safe UI (escape via {{ }}, no v-html).
         * Handles JSON and HTML bodies from NADA or the editor API.
         */
        normalizePublishError: function (error) {
            var out = {
                summary: 'Request failed',
                httpStatus: null,
                appStatus: null,
                bodyFormat: null,
                message: '',
                nada: null,
                rawBody: '',
                jsonDetail: null,
                ddiFallback: null
            };
            if (!error || !error.response) {
                out.summary = (error && error.message) ? error.message : 'Network error — no response from server.';
                return out;
            }
            out.httpStatus = error.response.status;
            var d = error.response.data;
            if (d == null) {
                out.summary = 'Empty error response (HTTP ' + out.httpStatus + ')';
                return out;
            }
            if (typeof d === 'string') {
                out.bodyFormat = this.detectErrorBodyFormat(d);
                out.rawBody = d.length > 20000 ? d.substring(0, 20000) + '\n…' : d;
                if (out.bodyFormat === 'json') {
                    try {
                        out.jsonDetail = JSON.parse(d);
                    } catch (e) {}
                }
                out.summary = out.bodyFormat === 'html'
                    ? 'Server returned HTML (HTTP ' + out.httpStatus + ')'
                    : (out.bodyFormat === 'json' ? 'Server returned JSON (HTTP ' + out.httpStatus + ')' : 'Server returned text (HTTP ' + out.httpStatus + ')');
                return out;
            }
            out.appStatus = d.status;
            out.message = typeof d.message === 'string' ? d.message : '';
            out.nada = d.response && typeof d.response === 'object' ? d.response : null;
            if (out.nada && out.nada.ddi_fallback_error) {
                out.ddiFallback = out.nada.ddi_fallback_error;
            }
            if (out.nada && out.nada.body_format) {
                out.bodyFormat = out.nada.body_format;
            } else if (out.message) {
                out.bodyFormat = this.detectErrorBodyFormat(out.message);
            }
            if (out.nada && out.nada.raw_body) {
                out.rawBody = out.nada.raw_body;
            } else if (out.message && (out.bodyFormat === 'html' || out.bodyFormat === 'text')) {
                out.rawBody = out.message;
            }
            if (out.nada && out.nada.response_ != null) {
                out.jsonDetail = out.nada.response_;
            } else if (out.message && out.bodyFormat === 'json') {
                try {
                    out.jsonDetail = JSON.parse(out.message);
                } catch (e) {}
            }
            if (out.nada && out.nada.status) {
                out.summary = 'Catalog HTTP ' + out.nada.status;
                if (out.message && out.message.length < 400) {
                    out.summary += ': ' + out.message;
                }
            } else if (out.message) {
                out.summary = out.message.length > 400 ? out.message.substring(0, 400) + '…' : out.message;
            } else {
                out.summary = 'Failed (HTTP ' + out.httpStatus + ')';
            }
            return out;
        },
        toggleSelectedResources: function(event)
        {
            const checked = event && event.target ? event.target.checked : !this.allOthersSelected;
            const vm = this;
            const otherSet = new Set(this.otherResourceIndices);
            this.resources_selected = this.resources_selected.filter(function(i) {
                return !otherSet.has(i);
            });
            if (checked) {
                this.otherResourceIndices.forEach(function(i) {
                    vm.resources_selected.push(i);
                });
            }
        },
        toggleSelectedMicrodataResources: function(event)
        {
            const checked = event && event.target ? event.target.checked : !this.allMicrodataSelected;
            const vm = this;
            const microdataSet = new Set(this.microdataResourceIndices);
            this.resources_selected = this.resources_selected.filter(function(i) {
                return !microdataSet.has(i);
            });
            if (checked) {
                this.microdataResourceIndices.forEach(function(i) {
                    vm.resources_selected.push(i);
                });
            }
        },
        isMicrodataDctype: function(dctype) {
            return dctype && String(dctype).indexOf('dat/micro') !== -1;
        },
        loadMicrodataStatus: function() {
            if (!this.isMicrodataProject) {
                this.microdata_status = null;
                return;
            }
            const vm = this;
            const url = CI.site_url + '/api/resources/microdata_status/' + this.ProjectID;
            axios.get(url)
                .then(function(response) {
                    if (response.data && response.data.status === 'success') {
                        vm.microdata_status = response.data;
                    }
                })
                .catch(function() {
                    vm.microdata_status = null;
                });
        },
        goGenerateMicrodata: function() {
            router.push('/external-resources/generate-microdata');
        },
        stalenessEntryForResource: function(resourceId) {
            if (!this.microdata_status || !this.microdata_status.microdata_resources) {
                return null;
            }
            return this.microdata_status.microdata_resources.find(function(entry) {
                return entry.resource && String(entry.resource.id) === String(resourceId);
            }) || null;
        },
        stalenessLabel: function(resourceId) {
            const entry = this.stalenessEntryForResource(resourceId);
            if (!entry || !entry.staleness) {
                return null;
            }
            const status = entry.staleness.status;
            if (status === 'current') {
                return { text: this.$t('microdata_status_current') || 'Current', color: 'success' };
            }
            if (status === 'stale') {
                return { text: this.$t('microdata_status_stale') || 'Stale', color: 'warning' };
            }
            if (status === 'missing_file') {
                return { text: this.$t('microdata_status_missing_file') || 'Missing file', color: 'error' };
            }
            return { text: status, color: 'grey' };
        },
        publishToCatalog: async function()
        {            
            if (this.catalog===false){
                alert(this.$t("select_catalog_for_publishing"));
                return false;
            }

            if(!this.hasAnyPublishSelection){
                alert(this.$t("please_select_at_least_one_option_to_publish"));
                return;
            }

            if (this.isIndicatorProject && !this.hasStudyIdno) {
                alert(this.$t('publish_study_idno_missing'));
                return false;
            }

            if (this.isIndicatorProject && this.publish_indicator_data && !this.indicatorDataPublishAllowed) {
                alert(this.$t('indicator_data_requires_metadata'));
                return false;
            }

            if (this.isIndicatorProject && this.publish_indicator_notes && !this.indicatorNotesPublishAllowed) {
                alert(this.$t('indicator_notes_require_metadata'));
                return false;
            }

            this.dialog_process=true;
            let formData=this.PublishOptions;
            vm=this;

            this.initPublishResponses();
            this.capturePublishSelectionSnapshot();
            this.is_publishing=true;
            this.is_publishing_completed=false;
            this.publish_progress_percent=null;
            this.publish_upload_detail=null;
            this.publish_file_upload_active=false;
            this.publish_cancel_requested=false;
            this.publish_was_cancelled=false;
            this.activeUploadCancel=null;

            if (!await this.saveUnsavedProjectIfNeeded()) {
                this.is_publishing=false;
                this.dialog_process=false;
                return false;
            }

            this.publish_processing_message=this.$t("preparing_project_export");
            var exportOk = await this.prepareProjectExport();
            if (!exportOk) {
                this.publish_processing_message=this.$t("publishing_completed");
                this.is_publishing=false;
                this.is_publishing_completed=true;
                return false;
            }
            if (this.isPublishCancelled()) {
                this.completePublishRun(true);
                return false;
            }

            if (this.publish_metadata==true){
                this.publish_processing_message=this.$t("publishing_project_metadata");
                var metadataOk = await this.publishProjectMetadata();
                if (metadataOk !== true) {
                    this.completePublishRun();
                    return false;
                }
            }
            if (this.isPublishCancelled()) {
                this.completePublishRun(true);
                return false;
            }

            if (this.isIndicatorProject && this.publish_dsd) {
                this.publish_processing_message=this.$t("publishing_dsd_to_nada");
                if (this.nadaDsdExists && this.dsd_overwrite !== true) {
                    this.publish_responses.dsd.messages.push(this.$t('dsd_skipped_already_exists'));
                } else {
                    await this.publishIndicatorExtras({
                        publish_dsd: true,
                        dsd_overwrite: this.dsd_overwrite === true,
                        publish_indicator_data: false
                    });
                }
            }
            if (this.isPublishCancelled()) {
                this.completePublishRun(true);
                return false;
            }

            if (this.isIndicatorProject && this.publish_indicator_data) {
                try {
                    await this.publishIndicatorDataStepByStep();
                } catch (error) {
                    if (this.isUploadCancelledError(error)) {
                        this.completePublishRun(true);
                        return false;
                    }
                }
            }
            if (this.isPublishCancelled()) {
                this.completePublishRun(true);
                return false;
            }

            // After the data structure and data: NADA checks the notes against the study's data structure.
            if (this.isIndicatorProject && this.publish_indicator_notes) {
                this.publish_processing_message=this.$t("publishing_indicator_notes_to_nada");
                await this.publishIndicatorExtras({ publish_indicator_notes: true });
            }
            if (this.isPublishCancelled()) {
                this.completePublishRun(true);
                return false;
            }

            if (this.publish_thumbnail==true){
                this.publish_processing_message=this.$t("publishing_project_thumbnail");
                try{
                    await this.publishProjectThumbnail();
                    this.publish_responses.thumbnail.messages.push(this.$t("thumbnail_published_successfully"));
                }catch(error){
                    console.log("publishing thumbnail failed", error);
                    this.publish_responses.thumbnail.errors.push(this.normalizePublishError(error));
                }
            }
            if (this.isPublishCancelled()) {
                this.completePublishRun(true);
                return false;
            }

            if (this.delete_nada_resources_before_publish && this.studyExistsOnNada) {
                await this.deleteNadaResourcesIfRequested();
            }
            if (this.isPublishCancelled()) {
                this.completePublishRun(true);
                return false;
            }

            if (this.publish_resources==true){
                this.publish_processing_message=this.$t("publishing_external_resources");
                try {
                    await this.publishExternalResoures();
                } catch (error) {
                    if (this.isUploadCancelledError(error)) {
                        this.completePublishRun(true);
                        return false;
                    }
                }
            }

            this.completePublishRun();
        },
        completePublishRun: function(wasCancelled) {
            var cancelled = wasCancelled === true || this.publish_cancel_requested === true;
            this.publish_file_upload_active = false;
            this.activeUploadCancel = null;
            this.publish_progress_percent = null;
            this.publish_upload_detail = null;
            this.publish_cancel_requested = false;
            if (cancelled) {
                this.publish_was_cancelled = true;
                this.publish_processing_message = this.$t('publish_cancelled');
            } else {
                this.publish_processing_message=this.$t("publish_completed_refreshing");
                this.loadCatalogInfo();
                this.publish_processing_message=this.$t("publishing_completed");
            }
            this.is_publishing=false;
            this.is_publishing_completed=true;
        },
        publishProjectMetadata: async function()
        {
            let formData=this.PublishOptions;
            vm=this;

            let nada_catalog=this.getConnectionInfo(this.catalog);
            
            if(!nada_catalog){
                alert(this.$t("catalog_was_not_found"));
                return false;
            }

            let url=CI.site_url + '/api/publish/' +this.ProjectID +'/' + nada_catalog.id;
        
            try {
                const response = await axios.post(url, formData, {});
                var data = response.data;
                if (!vm.metadataPublishSucceeded(data)) {
                    var failErr = {
                        response: {
                            status: response.status,
                            data: data && typeof data === 'object' ? data : { status: 'failed', message: String(data) }
                        }
                    };
                    vm.publish_responses.metadata.errors.push(vm.normalizePublishError(failErr));
                    return false;
                }
                var successMsg = vm.$t("metadata_publishing_updated_successfully");
                if (data && data.dataset && data.dataset.idno) {
                    successMsg = vm.$t("metadata_published_with_idno") + data.dataset.idno;
                }
                vm.publish_responses.metadata.messages.push(successMsg);
                var ddiWarning = vm.buildDdiFallbackWarning(data);
                if (ddiWarning) {
                    vm.publish_responses.metadata.warnings.push(ddiWarning);
                }
                return true;
            } catch (error) {
                console.log("publishing project failed", error);
                vm.publish_responses.metadata.errors.push(vm.normalizePublishError(error));
                return false;
            }
        },
        deleteNadaResourcesIfRequested: async function()
        {
            if (!this.delete_nada_resources_before_publish || !this.studyExistsOnNada) {
                return;
            }

            if (!window.confirm(this.$t('confirm_delete_all_nada_resources'))) {
                return;
            }

            try {
                this.publish_processing_message = this.$t('deleting_all_nada_resources');
                await this.deleteAllNadaResourcesBeforePublish();
                this.publish_responses.external_resources.messages.push(
                    this.$t('nada_resources_deleted_successfully')
                );
            } catch (error) {
                console.log('delete all NADA resources failed', error);
                this.publish_responses.external_resources.errors.push(this.normalizePublishError(error));
            }
        },
        deleteAllNadaResourcesBeforePublish: async function()
        {
            let nada_catalog = this.getConnectionInfo(this.catalog);
            if (!nada_catalog) {
                throw new Error(this.$t('catalog_was_not_found'));
            }

            let url = CI.site_url + '/api/publish/nada_resources_delete_all/'
                + this.ProjectID + '/' + nada_catalog.id;

            const response = await axios.post(url, {});
            if (response.data && response.data.status === 'failed') {
                throw new Error(response.data.message || 'Delete failed');
            }
            return response.data;
        },
        publishExternalResoures:  async function() 
        {
            if (this.resources_selected.length==0){
                return;
            }

            let vm=this;

            for (const idx of this.resources_selected) {
                if (vm.isPublishCancelled()) {
                    break;
                }
                vm.publish_processing_message=vm.$t("publishing_external_resource") + ": " + vm.ExternalResources[idx].title;
                try {
                    await vm.publishExternalResourceStepByStep(vm.ExternalResources[idx]);
                    vm.publish_responses.external_resources.messages.push( 
                        vm.ExternalResources[idx].title + ' ' + vm.$t("published_successfully")
                    );
                } catch (error) {
                    if (vm.isUploadCancelledError(error)) {
                        throw error;
                    }
                    console.error('Request ' + (idx + 1) + ' failed:', error.response || error);
                    var base = vm.normalizePublishError(error);
                    vm.publish_responses.external_resources.errors.push(Object.assign({}, base, {
                        resource_id: vm.ExternalResources[idx].id,
                        resource_title: vm.ExternalResources[idx].title
                    }));
                }
            }
        },
        resourceHasLocalFile: function(resource)
        {
            if (!resource || resource.filename === undefined || resource.filename === null) {
                return false;
            }
            var filename = String(resource.filename).trim();
            if (filename === '') {
                return false;
            }
            return !/^https?:\/\//i.test(filename);
        },
        updatePublishUploadProgress: function(progress, uploadLabel) {
            var percent = Number(progress && progress.progress);
            if (isNaN(percent) && progress && progress.total_chunks > 0) {
                percent = Math.round((Number(progress.uploaded_chunks) / Number(progress.total_chunks)) * 100);
            }
            if (isNaN(percent)) {
                percent = 0;
            }
            this.publish_progress_percent = percent;
            if (progress && progress.total_chunks != null) {
                this.publish_upload_detail = {
                    uploaded_chunks: progress.uploaded_chunks,
                    total_chunks: progress.total_chunks
                };
            }
            if (uploadLabel) {
                this.publish_processing_message = uploadLabel;
            }
        },
        uploadServerFileToNada: async function(options)
        {
            if (typeof NadaPublishUploader === 'undefined') {
                throw new Error('NADA publish uploader is not loaded');
            }

            let vm = this;
            let nada_catalog = options.catalogConnectionId
                ? { id: options.catalogConnectionId }
                : this.getConnectionInfo(this.catalog);
            if (!nada_catalog) {
                throw new Error(this.$t('catalog_was_not_found'));
            }

            vm.publish_file_upload_active = true;
            vm.publish_progress_percent = 0;
            vm.publish_upload_detail = null;
            if (options.uploadLabel) {
                vm.publish_processing_message = options.uploadLabel;
            }
            const uploadHandle = NadaPublishUploader.uploadServerSourceToNada({
                catalogConnectionId: nada_catalog.id,
                projectId: vm.ProjectID,
                source: options.source,
                resourceId: options.resourceId,
                onProgress: function (progress) {
                    vm.updatePublishUploadProgress(progress, options.uploadLabel);
                }
            });
            vm.activeUploadCancel = uploadHandle.cancel;

            try {
                const uploadResult = await uploadHandle.promise;
                vm.publish_progress_percent = 100;
                if (vm.publish_upload_detail) {
                    vm.publish_upload_detail.uploaded_chunks = vm.publish_upload_detail.total_chunks;
                }
                return uploadResult;
            } finally {
                vm.publish_file_upload_active = false;
                vm.activeUploadCancel = null;
                if (!vm.isPublishCancelled()) {
                    vm.publish_progress_percent = null;
                    vm.publish_upload_detail = null;
                }
            }
        },
        publishExternalResourceStepByStep: async function(resource)
        {
            let nada_catalog=this.getConnectionInfo(this.catalog);

            if(!nada_catalog){
                alert(this.$t("catalog_was_not_found"));
                return false;
            }

            let vm=this;
            let formData={
                "overwrite": this.resources_overwrite,
                "resource_id": resource.id,
                "sid": this.ProjectID,
                "catalog_id": nada_catalog.id
            };
            let url=CI.site_url + '/api/publish/external_resource/'+this.ProjectID +'/' + nada_catalog.id;

            if (this.catalogSupportsResumableUploads && this.resourceHasLocalFile(resource)) {
                const uploadLabel = vm.$t('uploading_external_resource_to_nada') + ': ' + resource.title;

                const uploadResult = await vm.uploadServerFileToNada({
                    source: 'external_resource',
                    resourceId: resource.id,
                    uploadLabel: uploadLabel
                });

                vm.publish_processing_message = vm.$t('publishing_external_resource') + ': ' + resource.title;
                formData.nada_upload_id = uploadResult.upload_id;
            }

            return axios.post(url, formData, {});
        },
        publishSingleResource: async function(resource)
        {
            return this.publishExternalResourceStepByStep(resource);
        },
        publishProjectThumbnail: async function()
        {
            let formData={
            }

            //let nada_catalog=this.catalog_connections[this.catalog];          
            let nada_catalog=this.getConnectionInfo(this.catalog);  

            if(!nada_catalog){
                alert(this.$t("catalog_was_not_found"));
                return false;
            }

            vm=this;            
            let url=CI.site_url + '/api/publish/thumbnail/'+this.ProjectID +'/' + nada_catalog.id;

            return axios.post(url,
                formData,
                {}            
            );
        },
        publishIndicatorExtras: async function(options)
        {
            let nada_catalog=this.getConnectionInfo(this.catalog);
            if(!nada_catalog){
                alert(this.$t("catalog_was_not_found"));
                return false;
            }

            let vm=this;
            let url=CI.site_url + '/api/publish/indicator/'+this.ProjectID +'/' + nada_catalog.id;

            try {
                const { data } = await axios.post(url, options || {});
                if (options && options.publish_dsd && data && data.dsd) {
                    if (data.dsd.status === 'skipped') {
                        vm.publish_responses.dsd.messages.push(vm.$t('dsd_skipped_already_exists'));
                    } else {
                        vm.publish_responses.dsd.messages.push(vm.$t('dsd_published_successfully'));
                    }
                }
                if (options && options.publish_indicator_data && data && data.data) {
                    vm.publish_responses.indicator_data.messages.push(vm.$t('indicator_data_published_successfully'));
                }
                if (options && options.publish_indicator_notes && data && data.notes) {
                    var notesCount = data.notes.count || 0;
                    vm.publish_responses.indicator_notes.messages.push(notesCount > 0
                        ? vm.$t('indicator_notes_published_successfully').replace('{count}', notesCount)
                        : vm.$t('indicator_notes_cleared_on_nada'));
                    (data.notes.warnings || []).forEach(function(w) {
                        vm.publish_responses.indicator_notes.messages.push(w);
                    });
                    if (vm.indicator_publish) {
                        vm.indicator_publish.nada_notes = { count: notesCount };
                    }
                }
            } catch (error) {
                console.log('indicator publish failed', error);
                var normalized = vm.normalizePublishError(error);
                if (options && options.publish_dsd) {
                    vm.publish_responses.dsd.errors.push(normalized);
                }
                if (options && (options.publish_indicator_data || options.nada_upload_id)) {
                    vm.publish_responses.indicator_data.errors.push(normalized);
                }
                if (options && options.publish_indicator_notes) {
                    vm.publish_responses.indicator_notes.errors.push(normalized);
                }
            }
        },
        publishIndicatorDataStepByStep: async function()
        {
            let nada_catalog=this.getConnectionInfo(this.catalog);
            if(!nada_catalog){
                alert(this.$t("catalog_was_not_found"));
                return false;
            }

            let vm=this;

            try {
                const uploadLabel = vm.$t('uploading_indicator_csv_to_nada');
                const uploadResult = await vm.uploadServerFileToNada({
                    source: 'indicator_data',
                    uploadLabel: uploadLabel
                });

                vm.publish_processing_message = vm.$t('publishing_indicator_data_to_nada');
                await vm.publishIndicatorExtras({
                    publish_indicator_data: true,
                    nada_upload_id: uploadResult.upload_id
                });
            } catch (error) {
                if (vm.isUploadCancelledError(error)) {
                    throw error;
                }
                console.log('indicator data step-by-step publish failed', error);
                if (vm.publish_responses.indicator_data.errors.length === 0) {
                    var normalized = vm.normalizePublishError(error);
                    if (!normalized.summary && error && error.message) {
                        normalized.summary = error.message;
                    }
                    vm.publish_responses.indicator_data.errors.push(normalized);
                }
            }
        },
        applyIndicatorPublishDefaults: function()
        {
            this.applyPublishOptionDefaults();
        },
        refreshIndicatorPublishLocal: function() {
            var vm = this;
            if (vm.ProjectType !== 'indicator' && vm.ProjectType !== 'timeseries') {
                return Promise.resolve();
            }
            var url = CI.base_url + '/api/indicator_dsd/binding/' + vm.ProjectID;
            return axios.get(url)
                .then(function(res) {
                    var data = res.data || {};
                    if (!vm.indicator_publish) {
                        vm.indicator_publish = { local: {}, nada_dsd: null, nada_data: null };
                    }
                    if (!vm.indicator_publish.local) {
                        vm.indicator_publish.local = {};
                    }
                    vm.indicator_publish.local.bound = !!data.bound;
                    vm.indicator_publish.local.has_published_data = !!data.has_published_data;
                    vm.indicator_publish.local.notes_count = data.notes_count != null ? data.notes_count : 0;
                    vm.indicator_publish.local.published_row_count = data.published_row_count != null
                        ? data.published_row_count
                        : null;
                    if (data.data_structure_reference) {
                        vm.indicator_publish.local.data_structure_reference = data.data_structure_reference;
                    }
                    vm.applyPublishOptionDefaults();
                })
                .catch(function(err) {
                    console.log('failed to refresh indicator publish state', err);
                });
        },
        async prepareProjectExport()
        {
            var ok = true;
            this.project_export_status=this.$t("exporting_metadata_to_json");
            ok = await this.exportGet(
                CI.site_url + '/api/editor/generate_json/' + this.ProjectID,
                this.$t('exporting_metadata_to_json')
            ) && ok;

            if (this.ProjectType=='survey' || this.ProjectType=='microdata'){
                this.project_export_status=this.$t("exporting_metadata_to_ddi");
                ok = await this.exportGet(
                    CI.site_url + '/api/editor/generate_ddi/' + this.ProjectID,
                    this.$t('exporting_metadata_to_ddi')
                ) && ok;
            }
            
            this.project_export_status=this.$t("exporting_external_resources_metadata_as_json");
            ok = await this.exportGet(
                CI.site_url + '/api/resources/write_json/' + this.ProjectID,
                this.$t('exporting_external_resources_metadata_as_json')
            ) && ok;
            this.project_export_status=this.$t("exporting_external_resources_as_rdf_xml");
            ok = await this.exportGet(
                CI.site_url + '/api/resources/write_rdf/' + this.ProjectID,
                this.$t('exporting_external_resources_as_rdf_xml')
            ) && ok;
            this.project_export_status = ok ? 'done' : 'failed';
            return ok;
        },
        loadCatalogConnections: function() {
            var vm = this;
            var url = CI.site_url + '/api/publish/catalog_connections';
            return axios.get(url)
            .then(function (response) {
                if (response.data) {
                    vm.catalog_connections = response.data.connections;
                }
            })
            .catch(function (error) {
                console.log(error);
            });
        },
        getRoutePublicationId: function () {
            var propId = parseInt(String(this.publicationId || ''), 10);
            if (!isNaN(propId) && propId > 0) {
                return propId;
            }
            var query = this.$route && this.$route.query ? this.$route.query : {};
            if (query.publication_id || query.publication_id === 0) {
                var routeId = parseInt(String(query.publication_id), 10);
                if (!isNaN(routeId) && routeId > 0) {
                    return routeId;
                }
            }
            var hash = window.location.hash || '';
            var qIndex = hash.indexOf('?');
            if (qIndex === -1) {
                return 0;
            }
            try {
                var params = new URLSearchParams(hash.substring(qIndex + 1));
                var hashId = parseInt(String(params.get('publication_id') || ''), 10);
                return isNaN(hashId) || hashId < 1 ? 0 : hashId;
            } catch (e) {
                return 0;
            }
        },
        schedulePublicationPrefill: function () {
            var vm = this;
            var runId = ++vm.publicationPrefillRunId;
            vm.publicationPrefillCatalogApplied = false;
            return Promise.all([
                vm.loadCatalogConnections(),
                vm.loadPublicationPrefill(),
            ]).then(function () {
                if (runId !== vm.publicationPrefillRunId) {
                    return;
                }
                vm.applyPublicationPrefillCatalog();
            });
        },
        ensurePrefillCatalogConnection: function (placement) {
            if (!placement || !placement.catalog_id) {
                return;
            }
            var catalogId = parseInt(String(placement.catalog_id), 10);
            if (isNaN(catalogId) || catalogId < 1) {
                return;
            }
            if (this.getConnectionInfo(catalogId)) {
                return;
            }
            this.catalog_connections.push({
                id: catalogId,
                title: placement.catalog_title || ('Catalog #' + catalogId),
                url: placement.catalog_url || '',
                type: placement.catalog_type || 'nada',
                has_credential: false,
            });
        },
        loadPublicationPrefill: function () {
            var vm = this;
            var publicationId = vm.getRoutePublicationId();
            if (!publicationId) {
                vm.publicationPrefill = null;
                return Promise.resolve(null);
            }
            return axios.get(CI.site_url + '/api/publish_requests/' + publicationId)
                .then(function (response) {
                    var data = response.data || {};
                    if (data.status && data.status !== 'success') {
                        vm.publicationPrefill = null;
                        return null;
                    }
                    if (String(data.sid) !== String(vm.ProjectID)) {
                        vm.publicationPrefill = null;
                        return null;
                    }
                    vm.publicationPrefill = data;
                    return data;
                })
                .catch(function (error) {
                    console.log('publication prefill failed', error);
                    vm.publicationPrefill = null;
                    return null;
                });
        },
        applyPublicationPrefillCatalog: function () {
            if (!this.publicationPrefill || !this.publicationPrefill.catalog_id) {
                return;
            }
            if (this.publicationPrefillCatalogApplied) {
                this.applyPendingPublicationPrefillOptions();
                return;
            }
            var catalogId = parseInt(String(this.publicationPrefill.catalog_id), 10);
            if (isNaN(catalogId) || catalogId < 1) {
                return;
            }
            this.ensurePrefillCatalogConnection(this.publicationPrefill);
            var connection = this.getConnectionInfo(catalogId);
            this.catalog = connection ? connection.id : catalogId;
            this.publicationPrefillCatalogApplied = true;
            this.onCatalogSelection();
        },
        applyPlacementOptionsToForm: function (options) {
            if (!options || typeof options !== 'object') {
                return;
            }
            if (options.access_policy !== undefined && options.access_policy !== null && options.access_policy !== '') {
                this.publish_options.access_policy.value = options.access_policy;
            }
            if (options.repositoryid !== undefined && options.repositoryid !== null) {
                this.publish_options.repositoryid.value = options.repositoryid;
            }
            if (options.data_remote_url !== undefined && options.data_remote_url !== null) {
                this.publish_options.data_remote_url.value = options.data_remote_url;
            }
            if (options.published !== undefined && options.published !== null && options.published !== '') {
                this.publish_options.published.value = String(options.published);
            }
        },
        applyPendingPublicationPrefillOptions: function () {
            if (!this.publicationPrefill || !this.publicationPrefill.options) {
                return;
            }
            this.applyPlacementOptionsToForm(this.publicationPrefill.options);
        },
        getConnectionInfo: function(id)
        {
            for (let i=0;i<this.catalog_connections.length;i++){
                if (this.catalog_connections[i].id==id){
                    return this.catalog_connections[i];
                }
            }

            return false
        },
        onCatalogSelection: function(){
            this.getProjectBasicInfo();
            this.loadCatalogInfo();
        },
        enumToItems: function (enumObj) {
            if (!enumObj || typeof enumObj !== 'object') return [];
            return Object.keys(enumObj).map(function (k) {
                return { text: enumObj[k], value: k };
            });
        },
        normalizeDataAccessList: function(codes) {
            if (Array.isArray(codes)) {
                var normalized = codes.filter(function (code) {
                    return code && code.type !== undefined && code.type !== null && String(code.type) !== '';
                }).map(function (code) {
                    return {
                        id: code.id,
                        type: code.type,
                        title: code.title || code.type
                    };
                });
                if (normalized.length > 0) {
                    return normalized;
                }
            }
            return this.enumToItems(this.publish_options.access_policy.enum).map(function (item) {
                return { title: item.text, type: item.value };
            });
        },
        applyStudyInfoToPublishOptions: function(studyInfo) {
            if (!studyInfo || studyInfo.status === 'failed' || studyInfo.status === 'error') {
                this.publish_options.overwrite.value = 'no';
                return;
            }

            if (studyInfo.published !== undefined && studyInfo.published !== null) {
                this.publish_options.published.value = String(studyInfo.published);
            }

            var accessPolicy = studyInfo.access_policy || studyInfo.data_access_type;
            if (accessPolicy !== undefined && accessPolicy !== null && accessPolicy !== '') {
                this.publish_options.access_policy.value = accessPolicy;
            }

            if (studyInfo.repositoryid !== undefined && studyInfo.repositoryid !== null) {
                this.publish_options.repositoryid.value = studyInfo.repositoryid;
            }

            if (studyInfo.remote_data_url !== undefined && studyInfo.remote_data_url !== null) {
                this.publish_options.data_remote_url.value = studyInfo.remote_data_url;
            }

            this.publish_options.overwrite.value = 'yes';
        },
        /**
         * Load collections and data_access_codes from NADA via backend (single endpoint).
         */
        loadCatalogInfo: function() {
            var vm = this;
            vm.collections_codes = [];
            vm.collections_linked = [];
            vm.data_access_list = [];
            vm.indicator_publish = null;
            vm.nada_version = null;
            vm.nada_resumable_uploads = false;

            if (vm.catalog === false || vm.catalog < 0){
                return;
            }

            var connection = vm.getConnectionInfo(vm.catalog);
            if (!connection){
                return;
            }

            var url = CI.site_url + '/api/publish/catalog_info/' + vm.ProjectID + '/' + connection.id;
            axios.get(url)
                .then(function (response) {
                    if (response.data.collections_codes){
                        vm.collections_codes = response.data.collections_codes;
                    }
                    vm.data_access_list = vm.normalizeDataAccessList(response.data.data_access_codes);
                    if (response.data.collections_linked) {
                        var raw = (response.data.collections_linked.collections && Array.isArray(response.data.collections_linked.collections))
                            ? response.data.collections_linked.collections
                            : (Array.isArray(response.data.collections_linked) ? response.data.collections_linked : []);
                        var arr = Array.isArray(raw) ? raw : (raw != null ? [raw] : []);
                        vm.collections_linked = arr.map(function (r) { return r != null ? String(r) : ''; }).filter(Boolean);
                    } else {
                        vm.collections_linked = [];
                    }
                    vm.study_info = response.data.study_info || null;
                    vm.nada_version = response.data.nada_version || null;
                    vm.nada_resumable_uploads = !!response.data.resumable_uploads;
                    if (response.data.indicator_publish) {
                        vm.indicator_publish = response.data.indicator_publish;
                        vm.applyIndicatorPublishDefaults();
                    } else {
                        vm.indicator_publish = null;
                    }
                    if (vm.catalog !== false && vm.catalog !== null) {
                        vm.$nextTick(function () {
                            vm.panels = vm.getDefaultExpandedPanels();
                            vm.applyPublishOptionDefaults();
                        });
                    } else {
                        vm.applyPublishOptionDefaults();
                    }
                    vm.$nextTick(function () {
                        vm.applyStudyInfoToPublishOptions(response.data.study_info || null);
                        vm.applyPendingPublicationPrefillOptions();
                    });
                })
                .catch(function (error) {
                    console.log("failed loading catalog info (collections, data access codes)", error);
                    var data = error.response && error.response.data;
                    vm.study_info = {
                        status: 'failed',
                        error: (data && (data.message != null)) ? data.message : (data ? JSON.stringify(data) : (error.message || 'Request failed'))
                    };
                });
        }
    },
    watch: {
        publicationId: function () {
            this.schedulePublicationPrefill();
        },
        '$route.query.publication_id': function () {
            this.schedulePublicationPrefill();
        },
        publish_metadata: function (val) {
            if (!val && !this.studyExistsOnNada && this.publish_indicator_data) {
                this.publish_indicator_data = false;
            }
            if (!val && !this.studyExistsOnNada && this.publish_indicator_notes) {
                this.publish_indicator_notes = false;
            }
        },
        resources_selected: {
            handler: function (val) {
                if (!val || val.length === 0) {
                    this.publish_resources = false;
                }
            },
            deep: true
        }
    },
    computed: {
        showPublishUploadProgress(){
            return this.publish_file_upload_active || this.publish_progress_percent != null;
        },
        ProjectID(){
            return this.$store.state.project_id;
        },
        StudyIDNO(){
            return this.project_info.study_idno;
        },
        hasStudyIdno(){
            var id = this.StudyIDNO;
            return id != null && String(id).trim() !== '';
        },
        studyExistsOnNada(){
            return !!(this.study_info
                && !this.catalogApiFailed(this.study_info)
                && (this.study_info.idno || this.study_info.title));
        },
        ProjectMetadata(){
            return this.$store.state.formData;
        },
        Datafiles(){
            return this.$store.state.data_files;
        },
        Variables(){
            return this.$store.state.variables;
        },
        ProjectType(){
            return this.$store.state.project_type;
        },
        ExternalResources()
        {
          return JSON.parse(JSON.stringify(this.$store.state.external_resources));
        },
        studyInfoJson(){
            if (!this.study_info) return '';
            try {
                return JSON.stringify(this.study_info, null, 2);
            } catch (e) {
                return String(this.study_info);
            }
        },
        studyCatalogErrorMessage(){
            if (!this.study_info || !this.study_info.error) return this.$t('study_not_found_in_catalog');
            var err = String(this.study_info.error);
            if (err.indexOf('IDNO-NOT-FOUND') !== -1) return this.$t('study_not_found_in_catalog');
            return err;
        },
        PublishOptions(){
            let items={};
            vm=this;
            Object.keys(this.publish_options).forEach(function eachKey(key) {                 
                items[key]=vm.publish_options[key]["value"];
            });

            return items;
        },
        CatalogConnections()
        {
            //add a new field connection_title [title + url]
            let connections=[];
            for (let i=0;i<this.catalog_connections.length;i++){
                let connection=this.catalog_connections[i];
                if (connection.type && connection.type !== 'nada') {
                    continue;
                }
                let title = connection.title + (connection.url ? (' - ' + connection.url) : '');
                if (!connection.has_credential) {
                    title += ' (' + this.$t('no_api_key') + ')';
                }
                connection.connection_title=title;
                connections.push(connection);
            }

            return connections;
        },
        TargetCatalogPublishedUrl(){
            let nada_catalog=this.getConnectionInfo(this.catalog);
            if(!nada_catalog){
                return '';
            }

            return nada_catalog.url + '/index.php/catalog/study/'+this.StudyIDNO;
        },
        catalogSelected(){
            return this.catalog !== false && this.catalog !== null;
        },
        queuePrefillActive: function () {
            return this.getRoutePublicationId() > 0 && !!this.publicationPrefill;
        },
        queuePrefillMissingApiKey: function () {
            if (!this.queuePrefillActive || !this.publicationPrefillCatalogApplied) {
                return false;
            }
            if (this.catalog === false || this.catalog === null) {
                return false;
            }
            var connection = this.getConnectionInfo(this.catalog);
            if (!connection) {
                return true;
            }
            return !connection.has_credential;
        },
        queuePrefillCatalogTitle: function () {
            if (this.publicationPrefill && this.publicationPrefill.catalog_title) {
                return this.publicationPrefill.catalog_title;
            }
            var connection = this.getConnectionInfo(this.catalog);
            return connection && connection.title ? connection.title : '';
        },
        CatalogSettingsUrl(){
            return CI.site_url + '/settings/catalogs';
        },
        /** True when a thumbnail file exists on the project (from basic_info). */
        hasProjectThumbnail(){
            var p = this.project_info;
            if (!p || typeof p.has_thumbnail === 'undefined') {
                return false;
            }
            return p.has_thumbnail === true || p.has_thumbnail === 1 || p.has_thumbnail === '1';
        },
        /** At least one external resource row is selected for publishing. */
        hasExternalResourcesPublishSelection(){
            return Array.isArray(this.resources_selected) && this.resources_selected.length > 0;
        },
        isIndicatorProject(){
            var t = this.ProjectType;
            // Versions have no data, notes or data structure to publish
            return (t === 'indicator' || t === 'timeseries') && !this.$store.getters.getIsIndicatorVersion;
        },
        canPublishDsd(){
            return this.isIndicatorProject
                && this.indicator_publish
                && this.indicator_publish.local
                && this.indicator_publish.local.bound
                && this.indicator_publish.local.data_structure_reference
                && this.indicator_publish.local.data_structure_reference.idno;
        },
        canPublishIndicatorData(){
            return this.isIndicatorProject
                && this.indicator_publish
                && this.indicator_publish.local
                && this.indicator_publish.local.has_published_data;
        },
        indicatorDataPublishAllowed(){
            if (!this.canPublishIndicatorData || !this.catalogSelected || !this.hasStudyIdno) {
                return false;
            }
            if (this.publish_metadata) {
                return true;
            }
            return this.studyExistsOnNada;
        },
        /** Data notes in the editor (0 when unknown). */
        localNotesCount(){
            var local = this.indicator_publish && this.indicator_publish.local;
            return local && local.notes_count ? Number(local.notes_count) : 0;
        },
        /** Data notes on NADA, or null when unknown (study not on NADA, or NADA without the notes API). */
        nadaNotesCount(){
            var n = this.indicator_publish && this.indicator_publish.nada_notes;
            return n && n.count != null ? Number(n.count) : null;
        },
        /** Notes need the study on NADA (published now or before) and its data structure. */
        indicatorNotesPublishAllowed(){
            if (!this.canPublishDsd || !this.catalogSelected || !this.hasStudyIdno) {
                return false;
            }
            return this.publish_metadata || this.studyExistsOnNada;
        },
        indicatorNotesPublishHint(){
            return this.$t('publish_indicator_notes_hint')
                .replace('{local}', this.localNotesCount)
                .replace('{nada}', this.nadaNotesCount === null ? '—' : this.nadaNotesCount);
        },
        catalogSupportsResumableUploads(){
            return !!this.nada_resumable_uploads;
        },
        nadaDsdExists(){
            return !!(this.indicator_publish
                && this.indicator_publish.nada_dsd
                && this.indicator_publish.nada_dsd.exists);
        },
        hasAnyPublishSelection(){
            return this.publish_metadata
                || this.publish_thumbnail
                || this.publish_resources
                || (this.delete_nada_resources_before_publish && this.studyExistsOnNada)
                || (this.isIndicatorProject && (this.publish_dsd || this.publish_indicator_data || this.publish_indicator_notes));
        },
        indicatorPublishInfoJson(){
            if (!this.indicator_publish) return '';
            try {
                return JSON.stringify(this.indicator_publish, null, 2);
            } catch (e) {
                return String(this.indicator_publish);
            }
        },
        isMicrodataProject(){
            const t = this.ProjectType;
            return t === 'survey' || t === 'microdata';
        },
        microdataResourceIndices(){
            const vm = this;
            const indices = [];
            this.ExternalResources.forEach(function(resource, index) {
                if (vm.isMicrodataDctype(resource.dctype)) {
                    indices.push(index);
                }
            });
            return indices;
        },
        otherResourceIndices(){
            const vm = this;
            const indices = [];
            this.ExternalResources.forEach(function(resource, index) {
                if (!vm.isMicrodataDctype(resource.dctype)) {
                    indices.push(index);
                }
            });
            return indices;
        },
        allMicrodataSelected(){
            const microdata = this.microdataResourceIndices;
            if (microdata.length === 0) {
                return false;
            }
            const vm = this;
            return microdata.every(function(i) {
                return vm.resources_selected.includes(i);
            });
        },
        allOthersSelected(){
            const others = this.otherResourceIndices;
            if (others.length === 0) {
                return false;
            }
            const vm = this;
            return others.every(function(i) {
                return vm.resources_selected.includes(i);
            });
        },
        canGenerateMicrodata(){
            return this.isMicrodataProject && (this.Datafiles && this.Datafiles.length > 0);
        }
    },  
    template: `
            <div :class="embedded ? 'publish-options-embedded section-form' : 'publish-options-page container-fluid pt-5 mt-5 mb-5 pb-5'">

                <component :is="embedded ? 'div' : 'v-card'" :class="embedded ? '' : 'page-card section-form'">
                    <div v-if="!embedded" class="page-card-head">
                        <div>
                            <h1 class="page-card-title">
                                <v-icon class="page-card-title-icon">mdi-cloud-upload-outline</v-icon>
                                {{$t("publish_to_nada")}}
                            </h1>
                            <div class="page-card-sub">{{$t("publish_to_nada_note")}}</div>
                        </div>
                    </div>

                    <div :class="embedded ? '' : 'pa-5'">
                    <div v-if="embedded" class="page-card-sub mb-4" style="margin-top: 0;">{{$t("publish_to_nada_note")}}</div>

                    <v-alert
                        v-if="queuePrefillMissingApiKey"
                        type="warning"
                        dense
                        text
                        class="mb-3"
                    >
                        <div>
                            {{ $t('publish_queue_missing_api_key', { catalog: queuePrefillCatalogTitle }) }}
                        </div>
                        <div class="mt-2">
                            <a :href="CatalogSettingsUrl" class="page-table-link">{{ $t('configure_catalog') }}</a>
                        </div>
                    </v-alert>

                    <div class="geo-import-meta mb-4">
                        <div class="d-flex align-center justify-space-between mb-1">
                            <label for="catalog_id" class="pissues-field-label mb-0">{{$t("catalog")}}</label>
                            <a class="page-table-link text-caption" :href="CatalogSettingsUrl">{{$t("configure_catalog")}}</a>
                        </div>
                        <v-select
                            v-model="catalog"
                            :items="CatalogConnections"
                            item-text="connection_title"
                            :return-object="false"
                            item-value="id"
                            @change="onCatalogSelection"
                            outlined
                            dense
                            hide-details
                            background-color="#fff"
                            class="page-field"
                        ></v-select>
                    </div>

                    <v-alert v-if="!catalogSelected" type="info" dense text class="mb-0 mt-3">
                        {{ $t('select_catalog_for_publishing') }}
                    </v-alert>

                    <template v-if="catalogSelected">
                    <v-alert v-if="hasStudyIdno" type="info" dense text class="mb-3 mt-3">
                        <strong>{{ $t('study_idno') }}:</strong> <span class="schemas-code ml-1">{{ StudyIDNO }}</span>
                    </v-alert>
                    <v-alert v-else-if="isIndicatorProject" type="warning" dense text class="mb-3 mt-3">
                        {{ $t('publish_study_idno_missing') }}
                    </v-alert>

                    <v-expansion-panels multiple v-model="panels" flat class="mt-3">
                        <v-expansion-panel>
                            <v-expansion-panel-header>
                                <div class="d-flex align-center">
                                    <v-icon v-if="studyExistsOnNada" color="success" small class="mr-2">mdi-check-circle</v-icon>
                                    {{$t("study_in_catalog")}} (NADA)
                                </div>
                            </v-expansion-panel-header>
                            <v-expansion-panel-content>
                                <div v-if="studyExistsOnNada">
                                    <pre class="pissues-pre" style="max-height:400px;"><code>{{ studyInfoJson }}</code></pre>
                                </div>
                                <div v-else class="text-muted py-2">
                                    <span v-if="study_info && (study_info.status === 'failed' || study_info.status === 'error')" class="text-danger">
                                        <v-icon small color="error" class="mr-1">mdi-alert-circle-outline</v-icon>{{ studyCatalogErrorMessage }}
                                    </span>
                                    <span v-else-if="study_info === null">{{ $t("loading") }}...</span>
                                </div>
                            </v-expansion-panel-content>
                        </v-expansion-panel>

                        <v-expansion-panel>
                            <v-expansion-panel-header>
                                {{$t("project_options")}}
                            </v-expansion-panel-header>
                            <v-expansion-panel-content>
                                <v-simple-table class="idsd-data-table sdmx-params-table">
                                    <thead>
                                        <tr>
                                            <th style="width: 34%;">{{$t("option")}}</th>
                                            <th>{{$t("value")}}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                    <template v-for="(kv,kv_key) in publish_options">
                                    <tr v-if="!kv.custom" :key="'pub-opt-' + kv_key">
                                        <td class="font-weight-medium">
                                            {{kv.title}}
                                        </td>
                                        <td>
                                            <v-text-field
                                                v-if="!kv.enum"
                                                v-model="kv.value"
                                                :disabled="!catalogSelected"
                                                outlined
                                                dense
                                                hide-details
                                                class="page-field"
                                            ></v-text-field>
                                            <v-select
                                                v-else
                                                v-model="kv.value"
                                                :items="enumToItems(kv.enum)"
                                                item-text="text"
                                                item-value="value"
                                                :disabled="!catalogSelected"
                                                outlined
                                                dense
                                                hide-details
                                                class="page-field"
                                                :placeholder="kv.title"
                                            ></v-select>
                                        </td>
                                    </tr>
                                    </template>
                                    <tr>
                                        <td class="font-weight-medium">{{$t("data_access")}}</td>
                                        <td>
                                            <v-select
                                                v-model="publish_options.access_policy.value"
                                                :items="data_access_list"
                                                item-text="title"
                                                item-value="type"
                                                :disabled="!catalogSelected"
                                                clearable
                                                outlined
                                                dense
                                                hide-details
                                                class="page-field"
                                                :placeholder="$t('data_access')"
                                            ></v-select>

                                            <div v-if="publish_options.access_policy.value=='remote'" class="mt-2">
                                                <label class="pissues-field-label">{{$t("Link to remote repository")}}</label>
                                                <v-text-field
                                                    v-model="publish_options.data_remote_url.value"
                                                    :disabled="!catalogSelected"
                                                    outlined
                                                    dense
                                                    hide-details
                                                    class="page-field"
                                                ></v-text-field>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td class="font-weight-medium">{{$t("collection")}}</td>
                                        <td>
                                            <v-select
                                                v-model="publish_options.repositoryid.value"
                                                :items="collections_codes"
                                                item-text="title"
                                                item-value="repositoryid"
                                                :disabled="!catalogSelected"
                                                clearable
                                                outlined
                                                dense
                                                hide-details
                                                class="page-field"
                                                :placeholder="$t('collection')"
                                            ></v-select>
                                        </td>
                                    </tr>
                                    <tr v-show="false">
                                        <td class="font-weight-medium">{{$t("collections_linked")}}</td>
                                        <td>
                                            <v-select
                                                v-model="collections_linked"
                                                :items="collections_codes"
                                                item-text="title"
                                                item-value="repositoryid"
                                                multiple
                                                chips
                                                small-chips
                                                readonly
                                                outlined
                                                dense
                                                hide-details
                                                class="page-field"
                                                :placeholder="$t('select_collections_linked')"
                                            ></v-select>
                                        </td>
                                    </tr>
                                    </tbody>
                                </v-simple-table>
                            </v-expansion-panel-content>
                        </v-expansion-panel>

                        <v-expansion-panel v-if="isIndicatorProject">
                            <v-expansion-panel-header>
                                {{$t("indicator_publish_status")}}
                            </v-expansion-panel-header>
                            <v-expansion-panel-content>
                                <div v-if="indicator_publish === null" class="idsd-loading">
                                    <v-progress-circular indeterminate size="18" width="2" color="primary"></v-progress-circular>
                                    <span>{{ $t("loading") }}...</span>
                                </div>
                                <div v-else>
                                    <v-alert v-if="!indicator_publish.local || !indicator_publish.local.bound" type="warning" dense text class="mb-3">
                                        {{ $t("no_dsd_bound_to_project") }}
                                    </v-alert>
                                    <div v-else class="ir-kv-list mb-3">
                                        <div><strong>{{ $t('study_idno') }}:</strong> <span class="schemas-code ml-1">{{ indicator_publish.local.study_idno || StudyIDNO || '—' }}</span></div>
                                        <div><strong>{{ $t("data_structure") }}:</strong> <span class="schemas-code ml-1">{{ indicator_publish.local.data_structure_reference && indicator_publish.local.data_structure_reference.idno ? indicator_publish.local.data_structure_reference.idno : '—' }}</span></div>
                                    </div>
                                    <div class="switch-control mt-3 pt-3 border-top">
                                        <v-switch
                                            v-model="publish_dsd"
                                            :value="true"
                                            :disabled="!canPublishDsd"
                                            :label="$t('publish_dsd_to_nada')"
                                            color="primary"
                                            dense
                                            hide-details
                                            class="ma-0 pa-0"
                                        ></v-switch>
                                        <v-switch
                                            v-if="publish_dsd && nadaDsdExists"
                                            v-model="dsd_overwrite"
                                            :true-value="true"
                                            :false-value="false"
                                            :label="$t('dsd_overwrite_on_nada')"
                                            color="primary"
                                            dense
                                            hide-details
                                            class="ma-0 pa-0"
                                        ></v-switch>
                                        <v-switch
                                            v-model="publish_indicator_data"
                                            :value="true"
                                            :disabled="!indicatorDataPublishAllowed"
                                            :label="$t('publish_indicator_data_to_nada')"
                                            color="primary"
                                            dense
                                            hide-details
                                            class="ma-0 pa-0"
                                        ></v-switch>
                                        <div v-if="canPublishIndicatorData && !indicatorDataPublishAllowed" class="switch-control-hint text-warning">
                                            {{ $t('indicator_data_requires_metadata') }}
                                        </div>
                                        <v-switch
                                            v-model="publish_indicator_notes"
                                            :true-value="true"
                                            :false-value="false"
                                            :disabled="!indicatorNotesPublishAllowed"
                                            :label="$t('publish_indicator_notes_to_nada')"
                                            color="primary"
                                            dense
                                            hide-details
                                            class="ma-0 pa-0"
                                        ></v-switch>
                                        <div class="switch-control-hint text-muted">{{ indicatorNotesPublishHint }}</div>
                                        <div v-if="canPublishDsd && !indicatorNotesPublishAllowed && catalogSelected" class="switch-control-hint text-warning">
                                            {{ $t('indicator_notes_require_metadata') }}
                                        </div>
                                    </div>
                                </div>
                            </v-expansion-panel-content>
                        </v-expansion-panel>

                        <v-expansion-panel>
                            <v-expansion-panel-header>
                                <div>
                                    <div>{{$t("external_resources")}}</div>
                                    <div class="page-card-sub" style="margin-top: 2px; font-weight: 400;">{{$t("select_external_resources_to_be_published")}}</div>
                                </div>
                            </v-expansion-panel-header>
                            <v-expansion-panel-content>
                                <div class="switch-control mb-3">
                                    <v-switch
                                        v-model="resources_overwrite"
                                        value="yes"
                                        :label="$t('overwrite_resources')"
                                        color="primary"
                                        dense
                                        hide-details
                                        class="ma-0 pa-0"
                                    ></v-switch>
                                </div>

                                <div v-if="isMicrodataProject" class="mb-4">
                                    <div class="d-flex align-center mb-2">
                                        <span class="pissues-field-label mb-0">{{ $t('microdata_resources') }}</span>
                                        <span class="templates-badge ml-2">{{ microdataResourceIndices.length }}</span>
                                    </div>
                                    <div
                                        v-if="microdataResourceIndices.length === 0 && canGenerateMicrodata"
                                        class="geo-import-meta d-flex align-start mb-4"
                                        style="gap: 12px;"
                                    >
                                        <v-icon color="primary" class="mt-1">mdi-database-export-outline</v-icon>
                                        <div>
                                            <div class="pissues-body-text">{{ $t('microdata_publish_empty_hint') }}</div>
                                            <v-btn color="primary" outlined small class="page-btn mt-2" @click="goGenerateMicrodata">
                                                {{ $t('generate_microdata_resource') }}
                                            </v-btn>
                                        </div>
                                    </div>
                                    <v-simple-table v-if="microdataResourceIndices.length > 0" fixed-header class="idsd-data-table pub-res-table mb-3">
                                        <thead>
                                            <tr>
                                                <th style="width: 36px;"><input type="checkbox" :checked="allMicrodataSelected" @change="toggleSelectedMicrodataResources"></th>
                                                <th>{{$t("title")}}</th>
                                                <th>{{$t("type")}}</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr v-for="resource_index in microdataResourceIndices" :key="'pub-micro-' + ExternalResources[resource_index].id">
                                                <td><input type="checkbox" :value="resource_index" v-model="resources_selected"></td>
                                                <td>
                                                    <div class="font-weight-medium">
                                                        {{ ExternalResources[resource_index].title }}
                                                        <v-chip
                                                            v-if="stalenessLabel(ExternalResources[resource_index].id)"
                                                            x-small
                                                            :color="stalenessLabel(ExternalResources[resource_index].id).color"
                                                            text-color="white"
                                                            class="ml-1"
                                                        >{{ stalenessLabel(ExternalResources[resource_index].id).text }}</v-chip>
                                                    </div>
                                                    <div class="text-caption text--secondary">{{ ExternalResources[resource_index].filename }}</div>
                                                </td>
                                                <td>{{ ExternalResources[resource_index].dctype }}</td>
                                            </tr>
                                        </tbody>
                                    </v-simple-table>
                                </div>

                                <div>
                                    <div class="d-flex align-center mb-2" style="gap: 8px;">
                                        <span class="pissues-field-label mb-0">{{ $t('external_resources') }}</span>
                                        <span class="templates-badge">{{ otherResourceIndices.length }}</span>
                                        <span v-if="ExternalResources.length > 0" class="text-caption text--secondary ml-1">
                                            <strong>{{resources_selected.length}}</strong> {{$t("n_selected")}}
                                        </span>
                                    </div>
                                    <v-simple-table v-if="ExternalResources.length > 0" fixed-header class="idsd-data-table pub-res-table">
                                        <thead>
                                            <tr>
                                                <th style="width: 36px;"><input type="checkbox" :checked="allOthersSelected" @change="toggleSelectedResources"></th>
                                                <th>{{$t("title")}}</th>
                                                <th>{{$t("type")}}</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr v-if="otherResourceIndices.length === 0">
                                                <td colspan="3" class="text-muted">{{ $t('no_external_resources_found') }}</td>
                                            </tr>
                                            <tr v-for="resource_index in otherResourceIndices" :key="'pub-other-' + ExternalResources[resource_index].id">
                                                <td><input type="checkbox" :value="resource_index" v-model="resources_selected"></td>
                                                <td>
                                                    <div class="font-weight-medium">{{ ExternalResources[resource_index].title }}</div>
                                                    <div class="text-caption text--secondary">{{ ExternalResources[resource_index].filename }}</div>
                                                </td>
                                                <td>{{ ExternalResources[resource_index].dctype }}</td>
                                            </tr>
                                        </tbody>
                                    </v-simple-table>
                                    <div v-else class="page-empty-state">
                                        {{$t("no_external_resources_found")}}
                                    </div>
                                </div>
                            </v-expansion-panel-content>
                        </v-expansion-panel>

                    </v-expansion-panels>

                                            
                    <div class="geo-import-meta switch-control mt-4 mb-4">
                        <div class="pissues-panel-title mb-2">{{$t("options")}}</div>

                        <v-switch
                            v-model="publish_metadata"
                            :value="true"
                            :label="$t('publish_project')"
                            color="primary"
                            dense
                            hide-details
                            class="ma-0 pa-0"
                        ></v-switch>

                        <v-switch
                            v-model="publish_thumbnail"
                            :value="true"
                            :disabled="!hasProjectThumbnail"
                            :label="$t('publish_thumbnail')"
                            color="primary"
                            dense
                            hide-details
                            class="ma-0 pa-0"
                        ></v-switch>

                        <v-switch
                            v-model="publish_resources"
                            :value="true"
                            :disabled="ExternalResources.length === 0"
                            :label="$t('external_resources') + (resources_selected.length>0?' ('+resources_selected.length+')':'')"
                            color="primary"
                            dense
                            hide-details
                            class="ma-0 pa-0"
                        ></v-switch>

                        <template v-if="studyExistsOnNada">
                            <v-switch
                                v-model="delete_nada_resources_before_publish"
                                :true-value="true"
                                :false-value="false"
                                :label="$t('delete_all_nada_resources_before_publish')"
                                color="primary"
                                dense
                                hide-details
                                class="ma-0 pa-0"
                            ></v-switch>
                            <v-alert
                                v-if="delete_nada_resources_before_publish"
                                type="warning"
                                dense
                                text
                                class="mt-2 mb-0"
                            >
                                {{ $t('delete_all_nada_resources_warning') }}
                            </v-alert>
                        </template>
                    </div>

                    <div v-if="hasStudyIdno" class="geo-import-meta mb-4">
                        <div class="pissues-field-label mb-1">{{ studyExistsOnNada ? $t('published_project_link') : $t('catalog_preview_link_note') }}</div>
                        <a :href="TargetCatalogPublishedUrl" target="_blank" class="page-table-link text-break">
                            {{TargetCatalogPublishedUrl}} <v-icon x-small color="primary">mdi-open-in-new</v-icon>
                        </a>
                    </div>

                    <div class="pissues-form-actions">
                        <v-btn :disabled="is_publishing==true" color="primary" small depressed class="page-btn page-btn-primary" @click="publishToCatalog()">
                            <v-icon left small>mdi-cloud-upload-outline</v-icon>
                            {{$t("publish")}}
                        </v-btn>
                    </div>

                    </template>

                    </div>
                </component>

                <!-- dialog -->
                <v-dialog v-model="dialog_process" max-width="720" persistent scrollable content-class="page-dialog">
                    <v-card class="page-card">
                        <div class="page-dialog-head">
                            <h2 class="page-dialog-title">{{$t('publish_project')}}</h2>
                            <v-btn v-if="is_publishing==false" icon small class="page-dialog-close" @click="dialog_process=false">
                                <v-icon small>mdi-close</v-icon>
                            </v-btn>
                        </div>

                        <div class="page-dialog-body">
                            <!-- show-status -->
                            <div v-if="is_publishing" class="geo-import-meta">
                                <div class="d-flex align-center" style="gap: 8px;">
                                    <v-progress-circular indeterminate size="18" width="2" color="primary"></v-progress-circular>
                                    <strong>{{ $t('publish_update_status') }}</strong>
                                </div>
                                <div class="page-card-sub mt-2">{{publish_processing_message}}<span v-if="!showPublishUploadProgress">...</span></div>
                                <template v-if="showPublishUploadProgress">
                                    <v-progress-linear
                                        class="mt-3 rounded"
                                        color="primary"
                                        height="10"
                                        :indeterminate="publish_progress_percent == null"
                                        :value="publish_progress_percent != null ? publish_progress_percent : 0"
                                    ></v-progress-linear>
                                    <div class="d-flex justify-space-between text-caption text--secondary mt-1">
                                        <span v-if="publish_upload_detail && publish_upload_detail.total_chunks">
                                            {{ publish_upload_detail.uploaded_chunks }} / {{ publish_upload_detail.total_chunks }}
                                        </span>
                                        <span v-else></span>
                                        <strong v-if="publish_progress_percent != null">{{ Math.ceil(publish_progress_percent) }}%</strong>
                                    </div>
                                </template>
                            </div>
                            <!-- end show-status -->

                            <div v-if="is_publishing_completed">
                                <v-alert v-if="publish_was_cancelled" type="warning" dense text class="mb-3">
                                    {{ $t('publish_cancelled') }}
                                </v-alert>

                                <div v-if="publish_responses.export.length>0" class="pub-result-section">
                                    <div class="pissues-panel-title mb-2">{{ $t('publish_export_step') }}</div>
                                    <v-alert v-for="(msg, export_index) in publish_responses.export" :key="'pub-export-err-' + export_index" type="error" dense text class="mb-2">
                                        {{ msg }}
                                    </v-alert>
                                </div>

                                <div v-if="publish_selection_snapshot && publish_selection_snapshot.publish_metadata" class="pub-result-section">
                                    <div class="pissues-panel-title mb-2">{{$t('metadata')}}</div>
                                    <div v-if="publish_responses.metadata.errors.length>0">
                                        <div class="text-danger font-weight-medium mb-2">
                                            <v-icon small color="error" class="mr-1">mdi-alert-circle-outline</v-icon>{{ $t('metadata_publishing_failed') }}
                                        </div>
                                        <div class="dfi-report-item pa-3 mb-2" v-for="(err, response_index) in publish_responses.metadata.errors" :key="'pub-meta-err-' + response_index">
                                            <div class="text-danger font-weight-bold">{{ err.summary }}</div>
                                            <div v-if="err.httpStatus != null" class="text-caption text--secondary">Editor API: HTTP {{ err.httpStatus }}</div>
                                            <div v-if="err.nada && err.nada.api_url" class="text-caption text--secondary text-break">URL: {{ err.nada.api_url }}</div>
                                            <div v-if="err.bodyFormat" class="text-caption text--secondary">Catalog response: {{ err.bodyFormat }}</div>
                                            <div v-if="err.ddiFallback" class="text-warning text-caption mt-1">DDI fallback: {{ err.ddiFallback }}</div>
                                            <pre v-if="err.jsonDetail != null" class="pissues-pre mt-2" style="max-height:240px;">{{ formatJsonForDisplay(err.jsonDetail) }}</pre>
                                            <pre v-if="err.nada && err.nada.ddi_fallback_details" class="pissues-pre mt-2" style="max-height:200px;">DDI import details: {{ formatJsonForDisplay(err.nada.ddi_fallback_details) }}</pre>
                                            <pre v-if="err.rawBody && err.jsonDetail == null" class="pissues-pre mt-2" style="max-height:240px;">{{ err.rawBody }}</pre>
                                        </div>
                                    </div>
                                    <template v-else>
                                        <div v-if="publish_responses.metadata.messages.length>0">
                                            <div class="pub-result-msg" v-for="(message, msg_index) in publish_responses.metadata.messages" :key="'pub-meta-msg-' + msg_index">
                                                <v-icon small color="success">mdi-check-circle-outline</v-icon>
                                                <span>{{ message }}</span>
                                            </div>
                                        </div>
                                        <div v-if="publish_responses.metadata.warnings && publish_responses.metadata.warnings.length>0" class="mt-2">
                                            <div class="dfi-report-item pa-3 mb-2" style="border-color: #f5d08a;" v-for="(warn, warn_index) in publish_responses.metadata.warnings" :key="'pub-meta-warn-' + warn_index">
                                                <div class="text-warning font-weight-bold">
                                                    <v-icon small color="warning" class="mr-1">mdi-alert-outline</v-icon>{{ warn.summary }}
                                                </div>
                                                <div v-if="warn.message" class="text-caption mt-1">
                                                    <strong>{{ $te('metadata_json_publish_error') ? $t('metadata_json_publish_error') : 'JSON publish error' }}:</strong> {{ warn.message }}
                                                </div>
                                                <div v-if="warn.httpStatus != null" class="text-caption text--secondary">Catalog HTTP {{ warn.httpStatus }}</div>
                                                <div v-if="warn.nada && warn.nada.api_url" class="text-caption text--secondary text-break">URL: {{ warn.nada.api_url }}</div>
                                                <div v-if="warn.bodyFormat" class="text-caption text--secondary">Catalog response: {{ warn.bodyFormat }}</div>
                                                <pre v-if="warn.jsonDetail != null" class="pissues-pre mt-2" style="max-height:240px;">{{ formatJsonForDisplay(warn.jsonDetail) }}</pre>
                                                <pre v-if="warn.rawBody && warn.jsonDetail == null" class="pissues-pre mt-2" style="max-height:240px;">{{ warn.rawBody }}</pre>
                                            </div>
                                        </div>
                                    </template>
                                </div>

                                <div v-if="publish_selection_snapshot && publish_selection_snapshot.is_indicator_project && publish_selection_snapshot.publish_dsd" class="pub-result-section">
                                    <div class="pissues-panel-title mb-2">{{$t('data_structure')}} (DSD)</div>
                                    <div v-if="publish_responses.dsd.errors.length>0">
                                        <div class="dfi-report-item pa-3 mb-2" v-for="(err, response_index) in publish_responses.dsd.errors" :key="'pub-dsd-err-' + response_index">
                                            <div class="text-danger font-weight-bold">{{ err.summary }}</div>
                                            <div v-if="err.httpStatus != null" class="text-caption text--secondary">Editor API: HTTP {{ err.httpStatus }}</div>
                                            <div v-if="err.nada && err.nada.api_url" class="text-caption text--secondary text-break">URL: {{ err.nada.api_url }}</div>
                                            <pre v-if="err.jsonDetail != null" class="pissues-pre mt-2" style="max-height:200px;">{{ formatJsonForDisplay(err.jsonDetail) }}</pre>
                                            <pre v-if="err.rawBody && err.jsonDetail == null" class="pissues-pre mt-2" style="max-height:200px;">{{ err.rawBody }}</pre>
                                        </div>
                                    </div>
                                    <div v-if="publish_responses.dsd.messages.length>0">
                                        <div class="pub-result-msg" v-for="(message, msg_index) in publish_responses.dsd.messages" :key="'pub-dsd-msg-' + msg_index">
                                            <v-icon small color="success">mdi-check-circle-outline</v-icon>
                                            <span>{{ message }}</span>
                                        </div>
                                    </div>
                                </div>

                                <div v-if="publish_selection_snapshot && publish_selection_snapshot.is_indicator_project && publish_selection_snapshot.publish_indicator_data" class="pub-result-section">
                                    <div class="pissues-panel-title mb-2">{{$t('indicator_data')}}</div>
                                    <div v-if="publish_responses.indicator_data.errors.length>0">
                                        <div class="dfi-report-item pa-3 mb-2" v-for="(err, response_index) in publish_responses.indicator_data.errors" :key="'pub-data-err-' + response_index">
                                            <div class="text-danger font-weight-bold">{{ err.summary }}</div>
                                            <div v-if="err.httpStatus != null" class="text-caption text--secondary">Editor API: HTTP {{ err.httpStatus }}</div>
                                            <div v-if="err.nada && err.nada.api_url" class="text-caption text--secondary text-break">URL: {{ err.nada.api_url }}</div>
                                            <div v-if="err.nada && err.nada.payload_idno" class="text-caption text--secondary">Study IDNO: {{ err.nada.payload_idno }}</div>
                                            <div v-if="err.bodyFormat" class="text-caption text--secondary">Catalog response: {{ err.bodyFormat }}</div>
                                            <pre v-if="err.jsonDetail != null" class="pissues-pre mt-2" style="max-height:240px;">{{ formatJsonForDisplay(err.jsonDetail) }}</pre>
                                            <pre v-if="err.rawBody && err.jsonDetail == null" class="pissues-pre mt-2" style="max-height:240px;">{{ err.rawBody }}</pre>
                                        </div>
                                    </div>
                                    <div v-if="publish_responses.indicator_data.messages.length>0">
                                        <div class="pub-result-msg" v-for="(message, msg_index) in publish_responses.indicator_data.messages" :key="'pub-data-msg-' + msg_index">
                                            <v-icon small color="success">mdi-check-circle-outline</v-icon>
                                            <span>{{ message }}</span>
                                        </div>
                                    </div>
                                </div>

                                <div v-if="publish_selection_snapshot && publish_selection_snapshot.is_indicator_project && publish_selection_snapshot.publish_indicator_notes" class="pub-result-section">
                                    <div class="pissues-panel-title mb-2">{{$t('indicator_notes')}}</div>
                                    <div v-if="publish_responses.indicator_notes.errors.length>0">
                                        <div class="dfi-report-item pa-3 mb-2" v-for="(err, response_index) in publish_responses.indicator_notes.errors" :key="'pub-notes-err-' + response_index">
                                            <div class="text-danger font-weight-bold">{{ err.summary }}</div>
                                            <div v-if="err.httpStatus != null" class="text-caption text--secondary">Editor API: HTTP {{ err.httpStatus }}</div>
                                            <div v-if="err.nada && err.nada.api_url" class="text-caption text--secondary text-break">URL: {{ err.nada.api_url }}</div>
                                            <div v-if="err.nada && err.nada.payload_idno" class="text-caption text--secondary">Study IDNO: {{ err.nada.payload_idno }}</div>
                                            <div v-if="err.bodyFormat" class="text-caption text--secondary">Catalog response: {{ err.bodyFormat }}</div>
                                            <pre v-if="err.jsonDetail != null" class="pissues-pre mt-2" style="max-height:240px;">{{ formatJsonForDisplay(err.jsonDetail) }}</pre>
                                            <pre v-if="err.rawBody && err.jsonDetail == null" class="pissues-pre mt-2" style="max-height:240px;">{{ err.rawBody }}</pre>
                                        </div>
                                    </div>
                                    <div v-if="publish_responses.indicator_notes.messages.length>0">
                                        <div class="pub-result-msg" v-for="(message, msg_index) in publish_responses.indicator_notes.messages" :key="'pub-notes-msg-' + msg_index">
                                            <v-icon small color="success">mdi-check-circle-outline</v-icon>
                                            <span>{{ message }}</span>
                                        </div>
                                    </div>
                                </div>

                                <div v-if="publish_selection_snapshot && publish_selection_snapshot.publish_thumbnail" class="pub-result-section">
                                    <div class="pissues-panel-title mb-2">{{$t('thumbnail')}}</div>
                                    <div v-if="publish_responses.thumbnail.errors.length>0">
                                        <div class="text-danger font-weight-medium mb-2">
                                            <v-icon small color="error" class="mr-1">mdi-alert-circle-outline</v-icon>{{ $t('thumbnail_publishing_failed') }}
                                        </div>
                                        <div class="dfi-report-item pa-3 mb-2" v-for="(err, response_index) in publish_responses.thumbnail.errors" :key="'pub-thumb-err-' + response_index">
                                            <div class="text-danger font-weight-bold">{{ err.summary }}</div>
                                            <div v-if="err.httpStatus != null" class="text-caption text--secondary">Editor API: HTTP {{ err.httpStatus }}</div>
                                            <div v-if="err.nada && err.nada.api_url" class="text-caption text--secondary text-break">URL: {{ err.nada.api_url }}</div>
                                            <div v-if="err.bodyFormat" class="text-caption text--secondary">Catalog response: {{ err.bodyFormat }}</div>
                                            <pre v-if="err.jsonDetail != null" class="pissues-pre mt-2" style="max-height:240px;">{{ formatJsonForDisplay(err.jsonDetail) }}</pre>
                                            <pre v-if="err.rawBody && err.jsonDetail == null" class="pissues-pre mt-2" style="max-height:240px;">{{ err.rawBody }}</pre>
                                        </div>
                                    </div>
                                    <div v-if="publish_responses.thumbnail.messages.length>0">
                                        <div class="pub-result-msg" v-for="(message, msg_index) in publish_responses.thumbnail.messages" :key="'pub-thumb-msg-' + msg_index">
                                            <v-icon small color="success">mdi-check-circle-outline</v-icon>
                                            <span>{{message}}</span>
                                        </div>
                                    </div>
                                </div>

                                <div v-if="publish_selection_snapshot && (publish_selection_snapshot.delete_nada_resources || (publish_selection_snapshot.publish_resources && publish_selection_snapshot.resources_selected_count > 0))" class="pub-result-section">
                                    <div class="pissues-panel-title mb-2">{{ $t('publish_external_resources_heading') }}</div>
                                    <div v-if="publish_responses.external_resources.messages.length>0" class="mb-2">
                                        <div class="pub-result-msg" v-for="(message, msg_index) in publish_responses.external_resources.messages" :key="'pub-res-msg-' + msg_index">
                                            <v-icon small color="success">mdi-check-circle-outline</v-icon>
                                            <span>{{message}}</span>
                                        </div>
                                    </div>
                                    <div v-if="publish_responses.external_resources.errors.length>0">
                                        <div class="dfi-report-item pa-3 mb-2" v-for="(err, response_index) in publish_responses.external_resources.errors" :key="'pub-res-err-' + response_index">
                                            <div class="font-weight-medium"><v-icon small color="error" class="mr-1">mdi-alert-circle-outline</v-icon>{{ err.resource_title }}</div>
                                            <div class="text-danger font-weight-bold text-caption mt-1">{{ err.summary }}</div>
                                            <div v-if="err.httpStatus != null" class="text-caption text--secondary">Editor API: HTTP {{ err.httpStatus }}</div>
                                            <div v-if="err.nada && err.nada.api_url" class="text-caption text--secondary text-break">URL: {{ err.nada.api_url }}</div>
                                            <div v-if="err.bodyFormat" class="text-caption text--secondary">Catalog response: {{ err.bodyFormat }}</div>
                                            <pre v-if="err.jsonDetail != null" class="pissues-pre mt-2" style="max-height:200px;">{{ formatJsonForDisplay(err.jsonDetail) }}</pre>
                                            <pre v-if="err.rawBody && err.jsonDetail == null" class="pissues-pre mt-2" style="max-height:200px;">{{ err.rawBody }}</pre>
                                        </div>
                                    </div>
                                </div>

                            </div>
                        </div>

                        <div class="page-dialog-actions">
                            <v-btn outlined small class="page-btn page-btn-danger" @click="requestPublishCancel()" v-if="is_publishing">
                                {{$t('cancel')}}
                            </v-btn>
                            <v-btn color="primary" small depressed class="page-btn page-btn-primary" @click="dialog_process=false" v-if="is_publishing==false">
                                {{$t('close')}}
                            </v-btn>
                        </div>
                    </v-card>
                </v-dialog>
                <!-- end dialog -->

            </div>          
            `    
});

