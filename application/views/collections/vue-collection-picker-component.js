/**
 * Pick one collection from the tree, for the dialogs of the collections page.
 *
 *   nodes      all collections, as made by vue-collections-component
 *   value      id of the picked collection, 0 for the top level, null for nothing yet
 *   exclude    ids that can't be picked
 *   top-level  offer "Top level"
 */
Vue.component('vue-collection-picker', {
    props: {
        nodes: {type: Array, required: true},
        value: {type: Number, default: null},
        exclude: {type: Array, default: () => []},
        topLevel: {type: Boolean, default: false}
    },
    data() {
        return {
            search: '',
            open: this.parentIds(this.value),
            max_rows: 200
        };
    },
    mounted: function() {
        const picked = this.$el.querySelector('[aria-checked="true"]');
        if (picked) {
            // scrolls the list only, not the dialog
            this.$refs.list.scrollTop = picked.offsetTop - this.$refs.list.clientHeight / 2;
        }
    },
    computed: {
        text() {
            return this.search.trim().toLocaleLowerCase();
        },
        excluded() {
            return new Set(this.exclude);
        },
        openIds() {
            return new Set(this.open);
        },
        // by name, with the path; or the open branches of the tree
        rows() {
            if (this.text) {
                return this.nodes.filter(node => node.title.toLocaleLowerCase().indexOf(this.text) !== -1);
            }
            const rows = [];
            const visit = node => {
                rows.push(node);
                if (this.openIds.has(node.id)) {
                    node.children.forEach(visit);
                }
            };
            this.nodes.filter(node => node.path.length === 0).forEach(visit);
            return rows;
        },
        visibleRows() {
            return this.rows.slice(0, this.max_rows);
        }
    },
    methods: {
        parentIds: function(id) {
            const pids = new Map(this.nodes.map(node => [node.id, Number(node.pid)]));
            const ids = [];
            // also opens the picked collection itself, to show what is in it
            while (pids.has(id) && ids.indexOf(id) === -1) {
                ids.push(id);
                id = pids.get(id);
            }
            return ids;
        },
        toggle: function(node) {
            this.open = this.openIds.has(node.id) ? this.open.filter(id => id !== node.id) : this.open.concat(node.id);
        }
    },
    template: `
        <div class="collection-picker">
            <div class="projects-search">
                <v-icon small>mdi-magnify</v-icon>
                <input type="text" dir="auto" v-model="search" :placeholder="$t('filter_collections')" :aria-label="$t('filter_collections')">
                <button v-if="search" type="button" class="projects-search-clear" :title="$t('clear')" :aria-label="$t('clear')" @click="search = ''">
                    <v-icon small>mdi-close</v-icon>
                </button>
            </div>
            <div ref="list" class="collection-picker-list" role="radiogroup" :aria-label="$t('Collections')">
                <div v-if="topLevel && !text" class="collection-picker-row">
                    <button type="button" role="radio" class="collection-picker-option" :class="{'is-on': value === 0}" :aria-checked="String(value === 0)" @click="$emit('input', 0)">
                        <v-icon small>mdi-file-tree-outline</v-icon><span>{{ $t('collections_top_level') }}</span>
                    </button>
                </div>
                <div v-for="node in visibleRows" :key="node.id" class="collection-picker-row" :style="text ? null : {'--depth': node.path.length}">
                    <template v-if="!text">
                        <button v-if="node.children.length" type="button" class="collections-toggle" :aria-expanded="String(openIds.has(node.id))" :aria-label="node.title" @click="toggle(node)">
                            <v-icon small>{{ openIds.has(node.id) ? 'mdi-chevron-down' : 'mdi-chevron-right' }}</v-icon>
                        </button>
                        <span v-else class="collections-toggle"></span>
                    </template>
                    <button type="button" role="radio" class="collection-picker-option" :class="{'is-on': value === node.id}" :aria-checked="String(value === node.id)"
                        :disabled="excluded.has(node.id)" @click="$emit('input', node.id)">
                        <v-icon small>mdi-folder-outline</v-icon>
                        <span>
                            <span dir="auto">{{ node.title }}</span>
                            <span v-if="text && node.path.length" class="collections-path d-block" dir="auto">{{ node.path.join(' / ') }}</span>
                        </span>
                    </button>
                </div>
                <div v-if="text && !rows.length" class="collection-picker-note">{{ $t('no_collections_match', {text: search.trim()}) }}</div>
                <div v-if="rows.length > max_rows" class="collection-picker-note">{{ $t('collections_picker_more', {count: max_rows}) }}</div>
            </div>
        </div>
    `
});
