/**
 * Change the UID of a custom template.
 * v-model: open; template: the template row ({uid, name, project_count, version_count}); emits update-uuid after a change.
 */
const TEMPLATE_UID_PATTERN = /^[a-zA-Z0-9-]{3,32}$/; // same rule as Editor_template_model::validate_uid_format

Vue.component('vue-template-uuid', {
    props: ['value', 'template'],
    data() {
        return {
            new_uid: '',
            saving: false,
            error: ''
        };
    },
    watch: {
        value: function(open) {
            if (open) {
                this.new_uid = '';
                this.error = '';
            }
        },
        new_uid: function() {
            this.error = '';
        }
    },
    computed: {
        dialog: {
            get: function() {
                return this.value;
            },
            set: function(value) {
                if (!this.saving) {
                    this.$emit('input', value);
                }
            }
        },
        trimmed() {
            return this.new_uid.trim();
        },
        formatError() {
            if (!this.trimmed || TEMPLATE_UID_PATTERN.test(this.trimmed)) {
                return '';
            }
            return this.$t('template_uid_format');
        },
        canSave() {
            return !!this.trimmed && !this.formatError && this.trimmed !== this.template.uid;
        },
        usage() {
            return (this.template.project_count || 0) + (this.template.version_count || 0);
        }
    },
    methods: {
        save: async function() {
            if (!this.canSave || this.saving) {
                return;
            }
            this.saving = true;
            this.error = '';
            try {
                await axios.post(CI.site_url + '/api/templates/uid/', {old_uid: this.template.uid, new_uid: this.trimmed});
                EventBus.$emit('onSuccess', this.$t('template_uid_changed', {uid: this.trimmed}));
                this.$emit('update-uuid', this.trimmed);
                this.saving = false;
                this.dialog = false;
            } catch (error) {
                const data = error && error.response && error.response.data;
                this.error = (data && (data.message || data.error)) || (typeof data === 'string' && data) || this.$t('failed');
                this.saving = false;
            }
        }
    },
    template: `
        <v-dialog v-model="dialog" max-width="520" :persistent="saving" content-class="page-dialog">
            <v-card class="page-card">
                <div class="page-dialog-head">
                    <div class="page-dialog-title">{{ $t('change_template_uid') }}</div>
                    <v-btn icon small :disabled="saving" @click="dialog = false" :aria-label="$t('close')"><v-icon small>mdi-close</v-icon></v-btn>
                </div>
                <div class="page-dialog-body">
                    <div class="template-dialog-subject" dir="auto">{{ template.name }}</div>
                    <div class="page-dialog-label">{{ $t('template_current_uid') }}</div>
                    <div class="template-dialog-uid">{{ template.uid }}</div>

                    <div v-if="usage" class="page-dialog-note is-info">{{ usage === 1 ? $t('template_uid_in_use_one') : $t('template_uid_in_use', {count: usage.toLocaleString()}) }}</div>

                    <label class="page-dialog-label mt-4" for="template-new-uid">{{ $t('new_uid') }}</label>
                    <v-text-field id="template-new-uid" v-model="new_uid" class="page-field template-uid-field" outlined dense autocomplete="off" spellcheck="false"
                        :error-messages="formatError" :hint="$t('template_uid_format')" persistent-hint autofocus @keydown.enter="save"></v-text-field>

                    <div v-if="error" class="page-dialog-note is-error" role="alert">{{ error }}</div>
                </div>
                <div class="page-dialog-actions">
                    <v-btn class="page-btn" outlined small :disabled="saving" @click="dialog = false">{{ $t('cancel') }}</v-btn>
                    <v-btn class="page-btn" color="primary" depressed small :loading="saving" :disabled="!canSave" @click="save">{{ $t('change_uid') }}</v-btn>
                </div>
            </v-card>
        </v-dialog>
    `
});
