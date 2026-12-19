// The name has to be typed when the collection has others under it: they are deleted too
Vue.component('vue-delete-collection', {
    mixins: [collectionDialogMixin],
    props: {
        node: {type: Object, required: true}
    },
    data() {
        return {
            typed: ''
        };
    },
    computed: {
        insideCount() {
            return this.idsInside(this.node).length;
        },
        confirmed() {
            return !this.insideCount || this.typed.trim() === this.node.title.trim();
        }
    },
    methods: {
        remove: function() {
            if (this.confirmed && !this.saving) {
                this.send('/delete/' + this.node.id, null, {message: this.$t('collection_deleted')});
            }
        }
    },
    template: `
        <v-dialog :value="true" max-width="520" scrollable :persistent="saving" content-class="page-dialog" @input="close">
            <v-card class="page-card">
                <div class="page-dialog-head">
                    <div class="page-dialog-title">{{ $t('delete_collection') }}</div>
                    <v-btn icon small :disabled="saving" @click="close" :aria-label="$t('close')"><v-icon small>mdi-close</v-icon></v-btn>
                </div>
                <div class="page-dialog-body">
                    <div class="collection-dialog-subject" dir="auto">{{ pathOf(node) }}</div>
                    <div v-if="insideCount" class="page-dialog-note is-warning" style="margin: 0 0 12px;">
                        {{ insideCount === 1 ? $t('collection_delete_inside_one') : $t('collection_delete_inside', {count: insideCount.toLocaleString()}) }}
                    </div>
                    <p class="page-dialog-help" style="margin-bottom: 0;">{{ $t('collection_delete_help') }}</p>
                    <div v-if="insideCount" class="page-dialog-section">
                        <label class="page-dialog-label" for="collection-delete-name">{{ $t('collection_delete_type_name', {title: node.title}) }}</label>
                        <v-text-field id="collection-delete-name" v-model="typed" class="page-field" dir="auto" autocomplete="off" outlined dense hide-details autofocus @keydown.enter="remove"></v-text-field>
                    </div>
                    <div v-if="error" class="page-dialog-note is-error" role="alert">{{ error }}</div>
                </div>
                <div class="page-dialog-actions">
                    <v-btn class="page-btn" outlined small :disabled="saving" @click="close">{{ $t('cancel') }}</v-btn>
                    <v-btn class="page-btn fm-btn-danger" color="error" depressed small :loading="saving" :disabled="!confirmed" @click="remove">{{ $t('delete') }}</v-btn>
                </div>
            </v-card>
        </v-dialog>
    `
});
