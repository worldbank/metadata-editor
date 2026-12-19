Vue.component('vue-duplicate-project-dialog', {
    props: ['value', 'project_id', 'project'],
    data() {
        return {
            is_processing: false,
            error: '',
        };
    },
    methods: {
        duplicateProject: function() {
            const vm = this;
            vm.is_processing = true;
            vm.error = '';

            axios.post(CI.site_url + '/api/editor/duplicate/' + vm.project_id, {})
                .then(function() {
                    vm.dialog = false;
                    EventBus.$emit('onSuccess', vm.$t('project_duplicated_successfully'));
                    vm.$emit('project-duplicated', 1);
                })
                .catch(function(error) {
                    vm.error = vm.$extractErrorMessage(error);
                })
                .finally(function() {
                    vm.is_processing = false;
                });
        },
    },
    computed: {
        dialog: {
            get: function() {
                return this.value;
            },
            set: function(newValue) {
                this.$emit('input', newValue);
            },
        },
        projectTitle: function() {
            return (this.project && this.project.title) ? this.project.title : '';
        },
    },
    template: `
        <div class="vue-duplicate-project-dialog">
            <v-dialog v-model="dialog" max-width="560" scrollable :persistent="is_processing" content-class="page-dialog">
                <v-card class="page-card">
                    <div class="page-dialog-head">
                        <div class="page-dialog-title">{{ $t('duplicate_project') }}</div>
                        <v-btn icon small @click="dialog = false" :aria-label="$t('close')" :disabled="is_processing"><v-icon small>mdi-close</v-icon></v-btn>
                    </div>
                    <div class="page-dialog-body">
                        <div v-if="projectTitle" class="page-dialog-subject" dir="auto">{{ projectTitle }}</div>
                        <p class="page-dialog-help" style="margin-bottom: 0;">{{ $t('duplicate_project_help') }}</p>
                        <div v-if="error" class="page-dialog-note is-error">{{ error }}</div>
                    </div>
                    <div class="page-dialog-actions">
                        <v-btn class="page-btn" outlined small :disabled="is_processing" @click="dialog = false">{{ $t('cancel') }}</v-btn>
                        <v-btn class="page-btn page-btn-primary" color="primary" depressed small :loading="is_processing" :disabled="is_processing" @click="duplicateProject">{{ $t('duplicate_project') }}</v-btn>
                    </div>
                </v-card>
            </v-dialog>
        </div>
    `,
});
