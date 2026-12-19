/// Dialog to manage tags for a project (add/remove). Used on projects list page when clicking tags on a card.
Vue.component('vue-project-tags-manage-dialog', {
    props: ['value', 'project_id', 'tags'],
    data: function () {
        return {
            localTags: [],
            add_tag_input: '',
            loading: false,
            dialog_loading: false
        };
    },
    watch: {
        value: function (open) {
            if (open && this.tags) {
                this.localTags = this.tags.map(function (t) { return { id: t.id, tag: t.tag, is_core: t.is_core }; });
            } else {
                this.add_tag_input = '';
            }
        },
        tags: function (val) {
            if (this.value && val) {
                this.localTags = val.map(function (t) { return { id: t.id, tag: t.tag, is_core: t.is_core }; });
            }
        }
    },
    computed: {
        dialog: {
            get: function () { return this.value; },
            set: function (v) { this.$emit('input', v); }
        }
    },
    methods: {
        removeTag: function (tag) {
            var vm = this;
            var sid = this.project_id;
            if (!sid) return;
            vm.dialog_loading = true;
            var url = CI.site_url + '/api/tags/remove_project_tags/' + sid;
            axios.post(url, { tags: [tag.id] })
                .then(function (response) {
                    vm.dialog_loading = false;
                    if (response.data && response.data.tags) {
                        vm.localTags = response.data.tags;
                    } else {
                        var idx = vm.localTags.findIndex(function (t) { return t.id === tag.id; });
                        if (idx > -1) vm.localTags.splice(idx, 1);
                    }
                    vm.$emit('tags-updated');
                })
                .catch(function (err) {
                    vm.dialog_loading = false;
                    var msg = (vm.$extractErrorMessage && vm.$extractErrorMessage(err)) || (err.response && err.response.data && err.response.data.message) || 'Failed';
                    if (vm.$alert) vm.$alert(msg, { color: 'error' }); else alert(msg);
                });
        },
        addTags: function () {
            var vm = this;
            var sid = this.project_id;
            var raw = (this.add_tag_input && this.add_tag_input.trim()) ? this.add_tag_input.trim() : '';
            if (!sid || !raw) return;
            var tags = raw.split(/[\n,]+/).map(function (s) { return s.trim(); }).filter(Boolean);
            if (tags.length === 0) return;
            vm.dialog_loading = true;
            var url = CI.site_url + '/api/tags/project/' + sid;
            axios.post(url, { tags: tags })
                .then(function (response) {
                    vm.dialog_loading = false;
                    vm.add_tag_input = '';
                    if (response.data && response.data.tags) {
                        vm.localTags = response.data.tags;
                    }
                    vm.$emit('tags-updated');
                })
                .catch(function (err) {
                    vm.dialog_loading = false;
                    var msg = (vm.$extractErrorMessage && vm.$extractErrorMessage(err)) || (err.response && err.response.data && err.response.data.message) || 'Failed';
                    if (vm.$alert) vm.$alert(msg, { color: 'error' }); else alert(msg);
                });
        }
    },
    template: `
        <div class="vue-project-tags-manage-dialog">
            <v-dialog v-model="dialog" max-width="560" scrollable content-class="page-dialog">
                <v-card class="page-card">
                    <div class="page-dialog-head">
                        <div class="page-dialog-title">{{ $t('tags') }}</div>
                        <v-btn icon small @click="dialog = false" :aria-label="$t('close')"><v-icon small>mdi-close</v-icon></v-btn>
                    </div>
                    <div class="page-dialog-body">
                        <label class="page-dialog-label">{{ $t('add_tags_placeholder') }}</label>
                        <div class="share-add-row">
                            <v-textarea
                                v-model="add_tag_input"
                                class="page-field"
                                rows="2"
                                outlined
                                dense
                                hide-details
                                no-resize
                                :placeholder="$t('add_tag')"
                            ></v-textarea>
                            <v-btn class="page-btn page-btn-primary" color="primary" depressed small :loading="dialog_loading" :disabled="!add_tag_input || !add_tag_input.trim() || dialog_loading" @click="addTags">
                                {{ $t('add') }}
                            </v-btn>
                        </div>

                        <div class="page-dialog-section">
                            <div class="page-dialog-label">{{ $t('tags') }} <span v-if="localTags.length">({{ localTags.length }})</span></div>
                            <div v-if="localTags.length" class="page-dialog-tags">
                                <span v-for="t in localTags" :key="'tag-' + t.id" class="projects-active-chip">
                                    <span class="projects-ellipsis" :title="t.tag">{{ t.tag }}</span>
                                    <button type="button" :disabled="dialog_loading" :title="$t('remove')" :aria-label="$t('remove') + ' ' + t.tag" @click="removeTag(t)"><v-icon x-small>mdi-close</v-icon></button>
                                </span>
                            </div>
                            <div v-else class="ov-empty">{{ $t('none') }}</div>
                        </div>
                    </div>
                    <div class="page-dialog-actions">
                        <v-btn class="page-btn" outlined small @click="dialog = false">{{ $t('done') }}</v-btn>
                    </div>
                </v-card>
            </v-dialog>
        </div>
    `
});
