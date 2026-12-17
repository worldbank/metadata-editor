// Adds the projects of a collection, and the access to them, to another collection
Vue.component('vue-copy-collection', {
    mixins: [collectionDialogMixin],
    props: {
        node: {type: Object, required: true},
        nodes: {type: Array, required: true}
    },
    data() {
        return {
            target: null
        };
    },
    methods: {
        copy: function() {
            const target = this.nodes.find(node => node.id === this.target);
            this.send('/copy', {source_id: this.node.id, target_id: this.target}, {
                message: this.$t('collection_copied', {title: target.title})
            });
        }
    },
    template: `
        <v-dialog :value="true" max-width="560" scrollable :persistent="saving" content-class="page-dialog" @input="close">
            <v-card class="page-card">
                <div class="page-dialog-head">
                    <div class="page-dialog-title">{{ $t('collection_copy_projects') }}</div>
                    <v-btn icon small :disabled="saving" @click="close" :aria-label="$t('close')"><v-icon small>mdi-close</v-icon></v-btn>
                </div>
                <div class="page-dialog-body">
                    <div class="collection-dialog-subject" dir="auto">{{ pathOf(node) }}</div>
                    <p class="page-dialog-help">{{ $t('collection_copy_help') }}</p>
                    <div class="page-dialog-label">{{ $t('collection_copy_to') }}</div>
                    <vue-collection-picker v-model="target" :nodes="nodes" :exclude="[node.id]"></vue-collection-picker>
                    <div v-if="error" class="page-dialog-note is-error" role="alert">{{ error }}</div>
                </div>
                <div class="page-dialog-actions">
                    <v-btn class="page-btn" outlined small :disabled="saving" @click="close">{{ $t('cancel') }}</v-btn>
                    <v-btn class="page-btn page-btn-primary" color="primary" depressed small :loading="saving" :disabled="target === null" @click="copy">{{ $t('copy') }}</v-btn>
                </div>
            </v-card>
        </v-dialog>
    `
});
