Vue.component('vue-create-revision-dialog', {
    props: ['value', 'project_id', 'project'],
    data() {
        return {
            revision: {},
            error: '',
            is_processing: false
        }
    },
    created:function(){
        this.revision = {
            sid: this.project_id,
            version_type: 'minor',
            version_notes: ''
        }
    },
    methods: {
        CreateRevision: function(){
            const vm = this;
            vm.is_processing = true;
            vm.error = '';

            axios.post(CI.site_url + '/api/versions/create', {
                "id": vm.project_id,
                "version_type": vm.revision.version_type,
                "version_notes": vm.revision.version_notes
            })
            .then(function(){
                vm.dialog = false;
                EventBus.$emit('onSuccess', vm.$t('version_created_successfully'));
                vm.$emit('revision-created', 1);
            })
            .catch(function(error){
                vm.error = vm.$extractErrorMessage(error);
            })
            .finally(function(){
                vm.is_processing = false;
            });
        }
    },
    computed:{
        versionTypes: function() {
            return [
                { value: 'major', text: this.$t('version_major') },
                { value: 'minor', text: this.$t('version_minor') },
                { value: 'patch', text: this.$t('version_patch') }
            ];
        },
        isIndicator: function() {
            return !!this.project && (this.project.type === 'indicator' || this.project.type === 'timeseries');
        },
        versions: function() {
            return (this.project && this.project.versions) || [];
        },
        dialog: {
            get: function () {
                return this.value;
            },
            set: function (newValue) {
                this.$emit('input', newValue);               
            }
       },
    },
    template: `
        <div class="vue-project-create-revision">
            <v-dialog v-model="dialog" max-width="560" scrollable :persistent="is_processing" content-class="page-dialog">
                <v-card class="page-card">
                    <div class="page-dialog-head">
                        <div class="page-dialog-title">{{ $t('create_version') }}</div>
                        <v-btn icon small @click="dialog = false" :aria-label="$t('close')" :disabled="is_processing"><v-icon small>mdi-close</v-icon></v-btn>
                    </div>
                    <div class="page-dialog-body">
                        <div v-if="project && project.title" class="page-dialog-subject" dir="auto">{{ project.title }}</div>

                        <div v-if="isIndicator" class="page-dialog-note">{{ $t('indicator_version_create_note') }}</div>

                        <div class="page-dialog-section">
                            <label class="page-dialog-label">{{ $t('version_type') }}</label>
                            <v-select
                                v-model="revision.version_type"
                                :items="versionTypes"
                                class="page-field page-field-short"
                                :menu-props="{ offsetY: true, contentClass: 'page-field-menu' }"
                                outlined
                                dense
                                hide-details
                            ></v-select>
                            <div class="page-dialog-note version-type-help" v-html="$t('version_type_help')"></div>
                        </div>

                        <div class="page-dialog-section">
                            <label class="page-dialog-label">{{ $t('version_notes') }}</label>
                            <v-textarea v-model="revision.version_notes" class="page-field" outlined dense hide-details rows="4"></v-textarea>
                        </div>

                        <div v-if="error" class="page-dialog-note is-error">{{ error }}</div>

                        <div v-if="versions.length" class="page-dialog-section">
                            <div class="page-dialog-label">{{ $t('version_history') }} ({{ versions.length }})</div>
                            <div class="share-people">
                                <div v-for="version in versions" :key="version.id" class="share-person version-row">
                                    <span class="version-number">V{{ version.version_number }}</span>
                                    <div class="share-person-main">
                                        <div class="version-notes">{{ version.version_notes || '–' }}</div>
                                        <div class="share-person-email">{{ momentDate(version.version_created) }}<span v-if="version.version_created_by_name"> · {{ version.version_created_by_name }}</span></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="page-dialog-actions">
                        <v-btn class="page-btn" outlined small :disabled="is_processing" @click="dialog = false">{{ $t('cancel') }}</v-btn>
                        <v-btn class="page-btn page-btn-primary" color="primary" depressed small :loading="is_processing" :disabled="is_processing" @click="CreateRevision">{{ $t('create_version') }}</v-btn>
                    </div>
                </v-card>
            </v-dialog>
        </div>
    `
});
