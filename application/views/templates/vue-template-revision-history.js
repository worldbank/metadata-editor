/**
 * Revision history of a template: who changed it and when, with the changes of each save.
 * v-model: open; template: the template row ({uid, name})
 *
 * Each entry holds a change record from Metadata_change_log: {summary: {added, removed, replaced}, patch: [{op, path, old, new}]}.
 * Older entries, or saves whose diff failed, have no patch: they are shown as JSON.
 */
const TEMPLATE_REVISIONS_PAGE_SIZE = 15;

Vue.component('vue-template-revision-history', {
    props: ['value', 'template'],
    data() {
        return {
            is_loading: false,
            load_error: '',
            history: [],
            total: 0,
            page: 1,
            open: []    // ids of the entries with their changes shown
        };
    },
    created: function() {
        if (this.value) {
            this.load();
        }
    },
    watch: {
        value: function(open) {
            if (open) {
                this.page = 1;
                this.open = [];
                this.load();
            }
        }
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
        pageCount() {
            return Math.ceil(this.total / TEMPLATE_REVISIONS_PAGE_SIZE);
        }
    },
    methods: {
        load: async function() {
            this.is_loading = true;
            this.load_error = '';
            try {
                const response = await axios.get(CI.site_url + '/api/templates/revisions/' + this.template.uid, {
                    params: {limit: TEMPLATE_REVISIONS_PAGE_SIZE, offset: (this.page - 1) * TEMPLATE_REVISIONS_PAGE_SIZE}
                });
                const data = (response.data && response.data.data) || {};
                this.history = data.history || [];
                this.total = parseInt(data.total, 10) || 0;
            } catch (error) {
                const data = error && error.response && error.response.data;
                this.load_error = (data && data.message) || this.$t('failed');
            } finally {
                this.is_loading = false;
            }
        },
        goToPage: function(page) {
            this.page = page;
            this.open = [];
            this.load();
        },
        initials: function(entry) {
            return userInitials({display_name: entry.user_name || entry.username || '?'});
        },
        dateLabel: function(date) {
            return shortDate(moment(date), this.$t.bind(this));
        },
        dateTitle: function(date) {
            return moment(date).format('LLL');
        },
        patch: function(entry) {
            const record = entry.metadata;
            return record && Array.isArray(record.patch) && record.patch.length ? record.patch : null;
        },
        summary: function(entry) {
            const record = entry.metadata || {};
            const summary = record.summary || {};
            const parts = [];
            if (summary.replaced) {
                parts.push(this.$t('template_changes_changed', {count: summary.replaced}));
            }
            if (summary.added) {
                parts.push(this.$t('template_changes_added', {count: summary.added}));
            }
            if (summary.removed) {
                parts.push(this.$t('template_changes_removed', {count: summary.removed}));
            }
            return parts.join(' · ');
        },
        isOpen: function(entry) {
            return this.open.indexOf(entry.id) !== -1;
        },
        toggle: function(entry) {
            this.open = this.isOpen(entry) ? this.open.filter(id => id !== entry.id) : this.open.concat([entry.id]);
        },
        // "/template/items/0/items/2/title" is "items 1 › items 3 › title" (positions counted from 1)
        pathLabel: function(path) {
            return String(path || '').replace(/^\/template/, '').split('/').filter(Boolean)
                .map(part => /^\d+$/.test(part) ? '#' + (parseInt(part, 10) + 1) : part.replace(/~1/g, '/').replace(/~0/g, '~'))
                .join(' › ') || '/';
        },
        valueLabel: function(value) {
            if (value === null || value === undefined) {
                return '';
            }
            const text = typeof value === 'string' ? value : JSON.stringify(value);
            return text.length > 300 ? text.substring(0, 300) + '…' : text;
        }
    },
    template: `
        <v-dialog v-model="dialog" max-width="880" scrollable content-class="page-dialog">
            <v-card class="page-card">
                <div class="page-dialog-head">
                    <div class="page-dialog-title">{{ $t('template_revision_history') }}</div>
                    <v-btn icon small @click="dialog = false" :aria-label="$t('close')"><v-icon small>mdi-close</v-icon></v-btn>
                </div>
                <div class="page-dialog-body">
                    <div class="template-dialog-subject" dir="auto">
                        {{ template.name }}
                        <span v-if="total" class="projects-count ml-2">{{ total === 1 ? $t('template_revisions_one') : $t('template_revisions', {count: total.toLocaleString()}) }}</span>
                    </div>

                    <div v-if="is_loading" class="page-empty-state"><v-progress-circular indeterminate color="primary"></v-progress-circular></div>
                    <div v-else-if="load_error" class="page-dialog-note is-error" role="alert">{{ load_error }}</div>
                    <div v-else-if="!history.length" class="page-empty-state">
                        <v-icon size="40">mdi-history</v-icon>
                        <div>{{ $t('template_no_revisions') }}</div>
                    </div>

                    <ol v-else class="template-revisions">
                        <li v-for="entry in history" :key="entry.id" class="template-revision">
                            <div class="template-revision-head">
                                <span class="share-avatar">{{ initials(entry) }}</span>
                                <div class="template-revision-main">
                                    <div><b>{{ entry.user_name || entry.username || $t('unknown') }}</b> <span class="template-revision-date" :title="dateTitle(entry.created)">{{ dateLabel(entry.created) }}</span></div>
                                    <div class="template-revision-summary">{{ summary(entry) || $t('template_revision_saved') }}</div>
                                </div>
                                <button type="button" class="projects-link" :aria-expanded="String(isOpen(entry))" @click="toggle(entry)">
                                    {{ isOpen(entry) ? $t('template_hide_changes') : $t('template_show_changes') }}
                                </button>
                            </div>

                            <div v-if="isOpen(entry)" class="template-revision-body">
                                <ul v-if="patch(entry)" class="template-changes">
                                    <li v-for="(change, index) in patch(entry)" :key="index" class="template-change">
                                        <span class="template-change-op" :class="'is-' + change.op">{{ $t('template_change_' + change.op) }}</span>
                                        <div class="template-change-main">
                                            <div class="template-change-path">{{ pathLabel(change.path) }}</div>
                                            <div v-if="change.op !== 'add' && valueLabel(change.old)" class="template-change-value is-old" dir="auto">{{ valueLabel(change.old) }}</div>
                                            <div v-if="change.op !== 'remove' && valueLabel(change.new)" class="template-change-value is-new" dir="auto">{{ valueLabel(change.new) }}</div>
                                        </div>
                                    </li>
                                </ul>
                                <template v-else>
                                    <div v-if="entry.metadata && entry.metadata.status === 'diff_failed'" class="page-dialog-note is-warning mt-0 mb-2">{{ $t('template_revision_no_diff') }}</div>
                                    <div class="template-revision-json"><vue-json-pretty :data="entry.metadata" :deep="1"></vue-json-pretty></div>
                                </template>
                            </div>
                        </li>
                    </ol>
                </div>
                <div class="page-dialog-actions">
                    <v-pagination v-if="pageCount > 1" class="projects-pagination mr-auto" :value="page" :length="pageCount" :total-visible="7" @input="goToPage"></v-pagination>
                    <v-btn class="page-btn" outlined small @click="dialog = false">{{ $t('close') }}</v-btn>
                </div>
            </v-card>
        </v-dialog>
    `
});
