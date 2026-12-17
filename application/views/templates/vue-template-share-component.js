/**
 * Share a template: who can view, edit or manage it.
 * v-model: open; template: the template row ({uid, name, owner_name})
 */
Vue.component('vue-template-share', {
    props: ['value', 'template'],
    computed: {
        dialog: {
            get: function() {
                return this.value;
            },
            set: function(value) {
                this.$emit('input', value);
            }
        }
    },
    template: `
        <v-dialog v-model="dialog" max-width="600" scrollable content-class="page-dialog">
            <v-card class="page-card">
                <div class="page-dialog-head">
                    <div class="page-dialog-title">{{ $t('share_template') }}</div>
                    <v-btn icon small @click="dialog = false" :aria-label="$t('close')"><v-icon small>mdi-close</v-icon></v-btn>
                </div>
                <div class="page-dialog-body">
                    <div class="template-dialog-subject" dir="auto">{{ template.name }}</div>
                    <p class="page-dialog-help">{{ $t('template_share_help') }}</p>
                    <vue-template-people v-if="dialog" :template_id="template.uid" list="share" :owner="{name: template.owner_name}"></vue-template-people>
                </div>
                <div class="page-dialog-actions">
                    <v-btn class="page-btn" outlined small @click="dialog = false">{{ $t('done') }}</v-btn>
                </div>
            </v-card>
        </v-dialog>
    `
});
