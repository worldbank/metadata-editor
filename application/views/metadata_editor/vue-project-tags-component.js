// Manage Project tags
Vue.component('vue-project-tags', {
    props: {
        projectId: { type: [Number, String], default: null },
        canEdit: { type: Boolean, default: null }
    },
    data: function () {
        return {
            project_tags: [],
            loading: false,
            dialog_add_tags: false,
            dialog_tag_input: '',
            dialog_loading: false
        };
    },
    computed: {
        effectiveProjectId: function () {
            if (this.projectId != null && this.projectId !== '') {
                return this.projectId;
            }
            return this.$store && this.$store.state ? this.$store.state.project_id : null;
        },
        effectiveCanEdit: function () {
            if (this.canEdit !== null && this.canEdit !== undefined) {
                return this.canEdit;
            }
            return this.$store && this.$store.getters ? this.$store.getters.getUserHasEditAccess : false;
        },
    },
    watch: {
        effectiveProjectId: function (val) {
            if (val) {
                this.loadProjectTags();
            } else {
                this.project_tags = [];
            }
        },
        dialog_add_tags: function (open) {
            if (!open) {
                this.dialog_tag_input = '';
            }
        }
    },
    created: function () {
        if (this.effectiveProjectId) {
            this.loadProjectTags();
        }
    },
    methods: {
        loadProjectTags: function () {
            var vm = this;
            var sid = this.effectiveProjectId;
            if (!sid) { return; }
            vm.loading = true;
            var url = CI.base_url + '/api/tags/project/' + sid;
            axios.get(url)
                .then(function (response) {
                    vm.loading = false;
                    if (response.data && response.data.tags) {
                        vm.project_tags = response.data.tags;
                    } else {
                        vm.project_tags = [];
                    }
                })
                .catch(function (err) {
                    vm.loading = false;
                    vm.project_tags = [];
                    if (vm.$extractErrorMessage) {
                        vm.$alert(vm.$extractErrorMessage(err), { color: 'error' });
                    }
                });
        },
        openAddTagsDialog: function () {
            if (!this.effectiveCanEdit || !this.effectiveProjectId) { return; }
            this.dialog_tag_input = '';
            this.dialog_add_tags = true;
        },
        addTagsFromDialog: function () {
            var vm = this;
            var sid = this.effectiveProjectId;
            if (!sid || !this.effectiveCanEdit) { return; }
            var raw = (this.dialog_tag_input && this.dialog_tag_input.trim()) ? this.dialog_tag_input.trim() : '';
            if (!raw) { return; }
            var tags = raw.split(/[\n,]+/).map(function (s) { return s.trim(); }).filter(Boolean);
            if (tags.length === 0) { return; }
            vm.dialog_loading = true;
            var url = CI.base_url + '/api/tags/project/' + sid;
            axios.post(url, { tags: tags })
                .then(function (response) {
                    vm.dialog_loading = false;
                    vm.dialog_add_tags = false;
                    vm.dialog_tag_input = '';
                    if (response.data && response.data.tags) {
                        vm.project_tags = response.data.tags;
                    } else {
                        vm.loadProjectTags();
                    }
                })
                .catch(function (err) {
                    vm.dialog_loading = false;
                    if (vm.$extractErrorMessage) {
                        vm.$alert(vm.$extractErrorMessage(err), { color: 'error' });
                    }
                });
        },
        removeTag: function (tag) {
            var vm = this;
            var sid = this.effectiveProjectId;
            if (!sid || !this.effectiveCanEdit) { return; }
            var payload = { tags: [typeof tag === 'object' && tag.id != null ? tag.id : (tag.tag || tag)] };
            vm.loading = true;
            var url = CI.base_url + '/api/tags/remove_project_tags/' + sid;
            axios.post(url, payload)
                .then(function (response) {
                    vm.loading = false;
                    if (response.data && response.data.tags) {
                        vm.project_tags = response.data.tags;
                    } else {
                        vm.loadProjectTags();
                    }
                })
                .catch(function (err) {
                    vm.loading = false;
                    if (vm.$extractErrorMessage) {
                        vm.$alert(vm.$extractErrorMessage(err), { color: 'error' });
                    }
                });
        }
    },
    template: `
    <div class="vue-project-tags-component">
        <v-card class="page-card">
            <div class="page-card-head">
                <h6 class="page-card-title">
                    {{ $t('Tags') }}
                    <span v-if="project_tags.length" class="page-group-count">{{ project_tags.length }}</span>
                    <v-progress-circular v-if="loading" indeterminate size="14" width="2" color="primary"></v-progress-circular>
                </h6>
                <div class="page-card-actions">
                    <v-btn v-if="effectiveCanEdit && effectiveProjectId" class="page-btn" outlined small @click="openAddTagsDialog">
                        <v-icon small>mdi-tag-plus-outline</v-icon>{{ $t('add_tags') }}
                    </v-btn>
                </div>
            </div>
            <div class="ov-card-body">
                <div v-if="!effectiveProjectId" class="ov-empty">{{ $t('Select a project') }}</div>
                <div v-else-if="project_tags.length === 0 && !loading" class="ov-empty">{{ $t('no_tags') }}</div>
                <div v-else class="ov-tags">
                    <span v-for="t in project_tags" :key="'tag-' + t.id" class="ov-tag">
                        {{ t.tag }}
                        <button v-if="effectiveCanEdit" type="button" class="ov-tag-remove" @click="removeTag(t)" :title="$t('remove')" :aria-label="$t('remove')">
                            <v-icon x-small>mdi-close</v-icon>
                        </button>
                    </span>
                </div>
            </div>
        </v-card>

        <v-dialog v-model="dialog_add_tags" max-width="500" persistent content-class="page-dialog">
            <v-card class="page-card">
                <div class="page-dialog-head">
                    <div class="page-dialog-title">{{ $t('add_tags') }}</div>
                    <v-btn icon small @click="dialog_add_tags = false" :disabled="dialog_loading" :aria-label="$t('close')"><v-icon small>mdi-close</v-icon></v-btn>
                </div>
                <div class="page-dialog-body">
                    <v-textarea
                        v-model="dialog_tag_input"
                        :placeholder="$t('add_tags_placeholder')"
                        rows="4"
                        outlined
                        dense
                        hide-details
                        auto-grow
                    ></v-textarea>
                </div>
                <div class="page-dialog-actions">
                    <v-btn class="page-btn" outlined small @click="dialog_add_tags = false" :disabled="dialog_loading">{{ $t('cancel') }}</v-btn>
                    <v-btn class="page-btn page-btn-primary" color="primary" depressed small :disabled="!dialog_tag_input || !dialog_tag_input.trim() || dialog_loading" :loading="dialog_loading" @click="addTagsFromDialog">
                        {{ $t('add') }}
                    </v-btn>
                </div>
            </v-card>
        </v-dialog>
    </div>
    `
});
