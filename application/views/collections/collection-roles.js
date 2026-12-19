/**
 * Access to a collection, for the access page and its dialog.
 *
 * Two separate lists: who can see and manage the collection, and what people can do with
 * the projects in it. A role in one list gives nothing in the other.
 */
const COLLECTION_ACCESS = {
    collection: {save: 'user_acl', remove: 'user_acl_remove'},
    projects: {save: 'user_project_access', remove: 'remove_user_project_access'}
};
const COLLECTION_ROLES = ['view', 'edit', 'admin'];

// no role: 0
function collectionRoleRank(role) {
    return COLLECTION_ROLES.indexOf(role) + 1;
}

const collectionRolesMixin = {
    computed: {
        roles() {
            return COLLECTION_ROLES;
        }
    },
    methods: {
        // e.g. "Collection owner" for admin; the names differ per list, the stored roles do not
        roleName: function(kind, role) {
            return this.$t(kind + '_role_' + role);
        },
        // kind: collection or projects; without a role the access is removed
        saveRole: function(kind, collectionId, userId, role) {
            const data = {collection_id: collectionId, user_id: userId};
            if (role) {
                data.permissions = role;
            }
            return axios.post(CI.site_url + '/api/collections/' + COLLECTION_ACCESS[kind][role ? 'save' : 'remove'], data);
        },
        errorText: function(error) {
            const data = error.response && error.response.data;
            // some of these requests answer with the message only
            return typeof data === 'string' && data ? data : this.$extractErrorMessage(error);
        }
    }
};
