/**
 * Access for an administrative metadata template, in two tabs:
 * who can manage the template (sharing), and who can fill in administrative metadata with it.
 * v-model: open; template: the template row ({uid, name, owner_name})
 */
Vue.component('vue-template-acl', {
    props: ['value', 'template'],
    data() {
        return {
            tab: 'share'
        };
    },
    computed: {
        dialog: {
            get: function() {
                return this.value;
            },
            set: function(value) {
                this.$emit('input', value);
            }
        },
        tabs() {
            return [
                {value: 'share', text: this.$t('template_access_tab')},
                {value: 'admin_meta', text: this.$t('template_admin_meta_tab')}
            ];
        }
    },
    template: `
        <v-dialog v-model="dialog" max-width="640" scrollable content-class="page-dialog">
            <v-card class="page-card">
                <div class="page-dialog-head">
                    <div class="page-dialog-title">{{ $t('share_template') }}</div>
                    <v-btn icon small @click="dialog = false" :aria-label="$t('close')"><v-icon small>mdi-close</v-icon></v-btn>
                </div>
                <div class="page-dialog-body">
                    <div class="template-dialog-subject" dir="auto">{{ template.name }}</div>
                    <div class="projects-tabs template-dialog-tabs" role="tablist">
                        <button v-for="item in tabs" :key="item.value" type="button" class="projects-tab" role="tab"
                            :class="{'is-on': tab === item.value}" :aria-selected="String(tab === item.value)" @click="tab = item.value">{{ item.text }}</button>
                    </div>
                    <p class="page-dialog-help">{{ tab === 'share' ? $t('template_share_help') : $t('template_admin_meta_help') }}</p>
                    <template v-if="dialog">
                        <vue-template-people v-show="tab === 'share'" :template_id="template.uid" list="share" :owner="{name: template.owner_name}"></vue-template-people>
                        <vue-template-people v-show="tab === 'admin_meta'" :template_id="template.uid" list="admin_meta"></vue-template-people>
                    </template>
                </div>
                <div class="page-dialog-actions">
                    <v-btn class="page-btn" outlined small @click="dialog = false">{{ $t('done') }}</v-btn>
                </div>
            </v-card>
        </v-dialog>
    `
});
