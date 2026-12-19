/**
 * Optional related data-file selection for dat/micro external resources.
 */
Vue.component('microdata-resource-datafile-links', {
    props: {
        value: { type: Array, default: () => [] },
        disabled: { type: Boolean, default: false },
        readonly: { type: Boolean, default: false }
    },
    computed: {
        dataFiles() {
            return this.$store.state.data_files || [];
        },
        selectedIds: {
            get() {
                return Array.isArray(this.value) ? this.value : [];
            },
            set(val) {
                this.$emit('input', val);
            }
        },
        selectionDisabled() {
            return this.disabled || this.readonly;
        },
        allFilesSelected() {
            return this.dataFiles.length > 0
                && this.selectedIds.length === this.dataFiles.length;
        },
        someFilesSelected() {
            return this.selectedIds.length > 0
                && this.selectedIds.length < this.dataFiles.length;
        }
    },
    methods: {
        toggleSelectAllFiles() {
            if (this.selectionDisabled) {
                return;
            }
            if (this.allFilesSelected) {
                this.selectedIds = [];
            } else {
                this.selectedIds = this.dataFiles.map(function(f) { return f.file_id; });
            }
        }
    },
    template: `
        <div class="microdata-resource-datafile-links">
            <div class="d-flex align-center mb-2" style="gap: 8px;">
                <span class="pissues-field-label mb-0">{{ $t('microdata_related_data_files') || 'Related data files' }}</span>
                <span v-if="dataFiles.length > 0" class="templates-badge">
                    {{ selectedIds.length }} / {{ dataFiles.length }} {{ $t('selected') || 'selected' }}
                </span>
            </div>
            <div v-if="dataFiles.length === 0" class="page-empty-state">
                {{ $t('microdata_no_data_files') || 'No data files in this project.' }}
            </div>
            <v-simple-table v-else fixed-header dense class="idsd-data-table pub-res-table">
                <thead>
                    <tr>
                        <th style="width: 44px;">
                            <v-checkbox
                                :value="allFilesSelected"
                                :indeterminate="someFilesSelected"
                                @change="toggleSelectAllFiles"
                                :disabled="selectionDisabled"
                                color="primary"
                                hide-details dense class="mt-0 pt-0"
                            ></v-checkbox>
                        </th>
                        <th>{{ $t('file') || 'File' }}</th>
                        <th>{{ $t('id') || 'ID' }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="file in dataFiles" :key="file.file_id">
                        <td>
                            <v-checkbox
                                v-model="selectedIds"
                                :value="file.file_id"
                                :disabled="selectionDisabled"
                                color="primary"
                                hide-details dense class="mt-0 pt-0"
                            ></v-checkbox>
                        </td>
                        <td class="font-weight-medium">{{ file.file_name || file.file_id }}</td>
                        <td><span class="schemas-code">{{ file.file_id }}</span></td>
                    </tr>
                </tbody>
            </v-simple-table>
            <div class="page-card-sub mt-2">
                {{ $t('microdata_related_data_files_hint') || 'Optional. Links this resource to editor data files for publish status tracking.' }}
            </div>
        </div>
    `
});
