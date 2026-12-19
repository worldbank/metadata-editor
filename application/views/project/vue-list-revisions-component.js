/// Versions of a project, shown under its row on the projects list page
Vue.component('vue-list-revisions', {
    props: ['revisions'],
    data: function() {
        return {
            expanded: [],   // ids of the versions with all their notes shown
            clipped: []     // ids of the versions with notes longer than two lines
        }
    },
    mounted: function() {
        this.findClippedNotes();
        window.addEventListener('resize', this.findClippedNotes);
    },
    beforeDestroy: function() {
        window.removeEventListener('resize', this.findClippedNotes);
    },
    watch: {
        revisions: function() {
            this.$nextTick(this.findClippedNotes);
        }
    },
    methods: {
        versionUrl: function(id) {
            return CI.site_url + '/editor/edit/' + id;
        },
        compareUrl: function(revision) {
            return CI.site_url + '/editor/compare?project1=' + revision.id + '&project2=' + revision.pid;
        },
        isExpanded: function(id) {
            return this.expanded.indexOf(id) !== -1;
        },
        toggleNotes: function(id) {
            this.expanded = this.isExpanded(id) ? this.expanded.filter(function(x) { return x !== id; }) : this.expanded.concat(id);
        },
        findClippedNotes: function() {
            const vm = this;
            this.clipped = (this.$refs.notes || []).filter(function(el) {
                // expanded notes aren't cut off, so they keep the button they have
                return vm.isExpanded(el.dataset.id) || el.scrollHeight > el.clientHeight + 1;
            }).map(function(el) { return el.dataset.id; });
        }
    },
    template: `
        <div class="versions-list">
            <table class="versions-table">
                <thead>
                    <tr>
                        <th class="versions-col-number" :title="$t('versions_read_only')">{{ $t('version') }}</th>
                        <th>{{ $t('version_notes') }}</th>
                        <th class="versions-col-created">{{ $t('created') }}</th>
                        <th class="versions-col-actions"></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="revision in revisions" :key="revision.id">
                        <td class="versions-col-number">
                            <a :href="versionUrl(revision.id)" :title="$t('view') + ' · IDNO: ' + (revision.idno || '–')" @click.prevent="$emit('edit-project', revision.id)">v{{ revision.version_number }}</a>
                        </td>
                        <td>
                            <div v-if="revision.version_notes" ref="notes" :data-id="String(revision.id)" class="versions-notes" :class="{'is-expanded': isExpanded(String(revision.id))}" dir="auto">{{ revision.version_notes }}</div>
                            <span v-else class="versions-none">–</span>
                            <button v-if="clipped.indexOf(String(revision.id)) !== -1" type="button" class="projects-link versions-more" :aria-expanded="String(isExpanded(String(revision.id)))" @click="toggleNotes(String(revision.id))">{{ isExpanded(String(revision.id)) ? $t('show_less') : $t('show_more') }}</button>
                        </td>
                        <td class="versions-col-created">
                            <div :title="momentDateTime(revision.version_created)">{{ momentShortDate(revision.version_created) }}</div>
                            <div v-if="revision.version_created_by_name" class="projects-changed-by projects-ellipsis">{{ revision.version_created_by_name }}</div>
                        </td>
                        <td class="versions-col-actions">
                            <a v-if="revision.pid && revision.pid > 0" class="projects-link" :href="compareUrl(revision)" target="_blank" rel="noopener" :title="$t('compare_with_current')">{{ $t('compare') }}</a>
                            <v-btn icon x-small class="versions-delete" :title="$t('delete_version')" :aria-label="$t('delete_version') + ' v' + revision.version_number" @click="$emit('delete-project', revision)">
                                <v-icon small>mdi-trash-can-outline</v-icon>
                            </v-btn>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    `
});
