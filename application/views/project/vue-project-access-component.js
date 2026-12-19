Vue.component('vue-project-access-dialog', {
    props: ['value', 'project_access'],
    methods: {
        initials: userInitials,
        roleLabel: function(permission) {
            const labels = { view: 'role_viewer', edit: 'role_editor', admin: 'role_admin' };
            return labels[permission] ? this.$t(labels[permission]) : permission;
        }
    },
    computed: {
        collaborators: function() {
            return this.project_access.collaborators || [];
        },
        collections: function() {
            return this.project_access.collections || [];
        },
        dialog: {
            get: function () {
                return this.value;
            },
            set: function (newValue) {
                this.$emit('input', newValue);
            }
        }
    },
    template: `
        <v-dialog v-model="dialog" max-width="560" scrollable content-class="page-dialog">
            <v-card class="page-card">
                <div class="page-dialog-head">
                    <div class="page-dialog-title">{{ $t('project_permissions') }}</div>
                    <v-btn icon small @click="dialog = false" :aria-label="$t('close')"><v-icon small>mdi-close</v-icon></v-btn>
                </div>
                <div class="page-dialog-body" v-if="project_access">
                    <div class="page-dialog-section">
                        <div class="page-dialog-label">{{ $t('project_owner') }}</div>
                        <div class="access-person" v-if="project_access.owner" :title="project_access.owner.username || project_access.owner.display_name">
                            <span class="ov-avatar">{{ initials(project_access.owner) }}</span>
                            <span class="access-name">{{ project_access.owner.display_name }}</span>
                        </div>
                        <div v-else class="ov-empty">{{ $t('none') }}</div>
                    </div>

                    <div class="page-dialog-section">
                        <div class="page-dialog-label">{{ $t('collaborators') }} <span v-if="collaborators.length">({{ collaborators.length }})</span></div>
                        <div v-if="!collaborators.length" class="ov-empty">{{ $t('no_collaborators') }}</div>
                        <div v-for="user in collaborators" :key="user.id" class="access-person" :title="user.username || user.display_name">
                            <span class="ov-avatar">{{ initials(user) }}</span>
                            <span class="access-name">{{ user.display_name }}</span>
                            <span class="ov-role" :class="'is-' + user.permissions">{{ roleLabel(user.permissions) }}</span>
                        </div>
                    </div>

                    <div class="page-dialog-section">
                        <div class="page-dialog-label">{{ $t('access_by_collections') }} <span v-if="collections.length">({{ collections.length }})</span></div>
                        <div v-if="!collections.length" class="ov-empty">{{ $t('none') }}</div>
                        <div v-for="(user, index) in collections" :key="index" class="access-person" :title="user.username || user.display_name">
                            <span class="ov-avatar">{{ initials(user) }}</span>
                            <span class="access-name">{{ user.display_name }} <span class="access-collection">{{ user.title }}</span></span>
                            <span class="ov-role" :class="'is-' + user.permissions">{{ roleLabel(user.permissions) }}</span>
                        </div>
                    </div>
                </div>
                <div class="page-dialog-actions">
                    <v-btn class="page-btn" outlined small @click="dialog = false">{{ $t('close') }}</v-btn>
                </div>
            </v-card>
        </v-dialog>
    `
});
