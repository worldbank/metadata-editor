Vue.component('vue-move-collection', {
    mixins: [collectionDialogMixin],
    props: {
        node: {type: Object, required: true},
        nodes: {type: Array, required: true}
    },
    data() {
        return {
            target: Number(this.node.pid) || 0
        };
    },
    computed: {
        current() {
            return Number(this.node.pid) || 0;
        },
        // not into itself, nor into anything under it
        excluded() {
            return [this.node.id].concat(this.idsInside(this.node));
        }
    },
    methods: {
        move: function() {
            this.send('/move', {source_id: this.node.id, target_id: this.target}, {
                message: this.$t('collection_moved', {title: this.node.title}),
                open: this.target
            });
        }
    },
    template: `
        <v-dialog :value="true" max-width="560" scrollable :persistent="saving" content-class="page-dialog" @input="close">
            <v-card class="page-card">
                <div class="page-dialog-head">
                    <div class="page-dialog-title">{{ $t('Move collection') }}</div>
                    <v-btn icon small :disabled="saving" @click="close" :aria-label="$t('close')"><v-icon small>mdi-close</v-icon></v-btn>
                </div>
                <div class="page-dialog-body">
                    <div class="collection-dialog-subject" dir="auto">{{ pathOf(node) }}</div>
                    <p class="page-dialog-help">{{ $t('collection_move_help') }}</p>
                    <div class="page-dialog-label">{{ $t('collection_move_into') }}</div>
                    <vue-collection-picker v-model="target" :nodes="nodes" :exclude="excluded" top-level></vue-collection-picker>
                    <div v-if="error" class="page-dialog-note is-error" role="alert">{{ error }}</div>
                </div>
                <div class="page-dialog-actions">
                    <v-btn class="page-btn" outlined small :disabled="saving" @click="close">{{ $t('cancel') }}</v-btn>
                    <v-btn class="page-btn page-btn-primary" color="primary" depressed small :loading="saving" :disabled="target === current" @click="move">{{ $t('move') }}</v-btn>
                </div>
            </v-card>
        </v-dialog>
    `
});
