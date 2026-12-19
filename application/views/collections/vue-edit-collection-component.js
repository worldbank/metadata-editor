// New collection (parent: where it goes, 0 for the top level) or edit one (node)
Vue.component('vue-edit-collection', {
    mixins: [collectionDialogMixin],
    props: {
        node: {type: Object, default: null},
        parent: {type: Number, default: 0},
        nodes: {type: Array, required: true}
    },
    data() {
        return {
            title: this.node ? this.node.title : '',
            description: this.node ? this.node.description : '',
            pid: this.parent
        };
    },
    computed: {
        heading() {
            if (this.node) {
                return this.$t('Edit collection');
            }
            return this.parent ? this.$t('create_sub_collection') : this.$t('create_collection');
        }
    },
    methods: {
        save: function() {
            if (!this.title.trim() || this.saving) {
                return;
            }
            const data = {title: this.title.trim(), description: this.description};
            if (this.node) {
                this.send('/update/' + this.node.id, data, {message: this.$t('collection_saved')});
            } else {
                data.pid = this.pid || null;
                this.send('', data, {message: this.$t('collection_created', {title: data.title}), open: this.pid});
            }
        }
    },
    template: `
        <v-dialog :value="true" max-width="560" scrollable persistent content-class="page-dialog">
            <v-card class="page-card">
                <div class="page-dialog-head">
                    <div class="page-dialog-title">{{ heading }}</div>
                    <v-btn icon small :disabled="saving" @click="close" :aria-label="$t('close')"><v-icon small>mdi-close</v-icon></v-btn>
                </div>
                <div class="page-dialog-body">
                    <div class="page-dialog-section">
                        <label class="page-dialog-label" for="collection-title">{{ $t('title') }}</label>
                        <v-text-field id="collection-title" v-model="title" class="page-field" dir="auto" maxlength="150" outlined dense hide-details autofocus @keydown.enter="save"></v-text-field>
                    </div>
                    <div class="page-dialog-section">
                        <label class="page-dialog-label" for="collection-description">{{ $t('description') }}</label>
                        <v-textarea id="collection-description" v-model="description" class="page-field" dir="auto" maxlength="500" rows="3" outlined dense hide-details></v-textarea>
                    </div>
                    <div v-if="!node" class="page-dialog-section">
                        <div class="page-dialog-label">{{ $t('collection_inside') }}</div>
                        <vue-collection-picker v-model="pid" :nodes="nodes" top-level></vue-collection-picker>
                    </div>
                    <div v-if="error" class="page-dialog-note is-error" role="alert">{{ error }}</div>
                </div>
                <div class="page-dialog-actions">
                    <v-btn class="page-btn" outlined small :disabled="saving" @click="close">{{ $t('cancel') }}</v-btn>
                    <v-btn class="page-btn page-btn-primary" color="primary" depressed small :loading="saving" :disabled="!title.trim()" @click="save">{{ node ? $t('save') : $t('create') }}</v-btn>
                </div>
            </v-card>
        </v-dialog>
    `
});
