/**
 * Shared by the dialogs of the collections page. They are created when they open
 * (v-if) and emit "close", and "saved" with what to tell the user.
 */
const collectionDialogMixin = {
    data() {
        return {
            saving: false,
            error: ''
        };
    },
    mounted: function() {
        // on the document: the focus can be outside the dialog, e.g. after a failed request
        document.addEventListener('keydown', this.closeOnEscape);
    },
    beforeDestroy: function() {
        document.removeEventListener('keydown', this.closeOnEscape);
    },
    methods: {
        close: function() {
            if (!this.saving) {
                this.$emit('close');
            }
        },
        closeOnEscape: function(event) {
            if (event.key === 'Escape') {
                this.close();
            }
        },
        // the dialog stays open, with the message, when the request fails
        send: function(url, data, saved) {
            this.saving = true;
            this.error = '';
            return axios.post(CI.site_url + '/api/collections' + url, data)
                .then(() => this.$emit('saved', saved))
                .catch(error => {
                    const response = error.response && error.response.data;
                    // delete answers with the message only
                    this.error = typeof response === 'string' && response ? response : this.$extractErrorMessage(error);
                })
                .finally(() => {
                    this.saving = false;
                });
        },
        pathOf: function(node) {
            return node.path.concat(node.title).join(' / ');
        },
        // ids of everything under the collection
        idsInside: function(node) {
            return node.children.reduce((ids, child) => ids.concat(child.id, this.idsInside(child)), []);
        }
    }
};
