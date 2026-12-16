/// Geospatial features list component
Vue.component('geospatial-features', {
    props: ['index'],
    data: function () {    
        return {
            selected_features: [],
            select_all_features: false,
            dialog: {
                show: false,
                title: '',
                loading_message: '',
                message_success: '',
                message_error: '',
                is_loading: false
            },
            refresh_dialog: {
                show: false,
                feature_name: '',
                is_refreshing: false,
                status_message: '',
                error_message: '',
                job_id: null,
                feature_id: null
            },
            search_keywords: '',
            sort_by: 'name',
            sort_order: 'ASC'
        }
    },
    mounted: function(){
        if (this.isGeospatialProject) {
            this.loadGeospatialFeatures();
        }
    },
    methods: {
        loadGeospatialFeatures: function() {
            vm = this;
            let url = CI.base_url + '/api/geospatial-features/' + this.ProjectID;
            
            axios.get(url)
            .then(function (response) {
                if (response.data.status === 'success') {
                    vm.$store.commit('setGeospatialFeatures', response.data.features);
                }
            })
            .catch(function (error) {
                console.error('Failed to load geospatial features:', error);
            });
        },
        
        
        editFeature: function(feature) {
            if (feature && feature.id) {
                this.$router.push('/geospatial-features/edit/' + feature.id);
            }
        },
        
        
        deleteFeature: function(feature) {
            if (!confirm(this.$t("confirm_delete") + ' ' + feature.name)) {
                return;
            }
            
            vm = this;
            let url = CI.base_url + '/api/geospatial-features/' + feature.id;
            
            axios.delete(url)
            .then(function (response) {
                if (response.data.status === 'success') {
                    vm.loadGeospatialFeatures();
                }
            })
            .catch(function (error) {
                console.error('Failed to delete geospatial feature:', error);
            });
        },
        
        refreshFeatureMetadata: function(feature) {
            if (!feature || !feature.id) {
                return;
            }
            
            if (!feature.file_name) {
                alert(this.$t('cannot_refresh_no_file'));
                return;
            }
            
            if (!confirm(this.$t('refresh_metadata_for') + ' "' + feature.name + '"? ' + this.$t('reload_metadata_confirmation'))) {
                return;
            }
            
            // Show refresh dialog
            this.refresh_dialog.show = true;
            this.refresh_dialog.feature_name = feature.name;
            this.refresh_dialog.is_refreshing = true;
            this.refresh_dialog.status_message = this.$t('Starting metadata refresh...');
            this.refresh_dialog.error_message = '';
            this.refresh_dialog.feature_id = feature.id;
            this.refresh_dialog.job_id = null;
            
            // Start metadata refresh job
            this.startMetadataRefresh(feature.id);
        },
        
        startMetadataRefresh: function(featureId) {
            const vm = this;
            const url = CI.base_url + '/api/geospatial_features/metadata_refresh/' + this.ProjectID;
            
            axios.post(url, { feature_id: featureId })
            .then(function (response) {
                if (response.data.status === 'success') {
                    vm.refresh_dialog.job_id = response.data.job_id;
                    vm.refresh_dialog.status_message = vm.$t('Metadata extraction in progress...');
                    
                    // Start polling for completion
                    vm.pollRefreshStatus();
                } else {
                    vm.refresh_dialog.is_refreshing = false;
                    vm.refresh_dialog.error_message = response.data.message || vm.$t('failed_to_start_metadata_refresh');
                }
            })
            .catch(function (error) {
                console.error('Failed to start metadata refresh:', error);
                vm.refresh_dialog.is_refreshing = false;
                vm.refresh_dialog.error_message = error.response?.data?.message || vm.$t('failed_to_start_metadata_refresh');
            });
        },
        
        pollRefreshStatus: function() {
            const vm = this;
            const url = CI.base_url + '/api/geospatial_features/metadata_refresh_status/' + this.ProjectID;
            const payload = {
                job_id: this.refresh_dialog.job_id,
                feature_id: this.refresh_dialog.feature_id
            };
            
            axios.post(url, payload)
            .then(function (response) {
                if (response.data.status === 'success') {
                    // Refresh completed successfully
                    vm.refresh_dialog.is_refreshing = false;
                    vm.refresh_dialog.status_message = vm.$t('Metadata refreshed successfully!');
                    if (response.data.not_in_file && response.data.not_in_file.length > 0) {
                        vm.refresh_dialog.status_message += ' ' + vm.$t('fields_not_in_file') + ': ' + response.data.not_in_file.join(', ');
                    }
                    
                    // Reload features list
                    vm.loadGeospatialFeatures();
                } else if (response.data.status === 'processing') {
                    // Still processing, poll again after 2 seconds
                    vm.refresh_dialog.status_message = vm.$t('Processing metadata...') + ' (' + response.data.job_status + ')';
                    setTimeout(function() {
                        vm.pollRefreshStatus();
                    }, 2000);
                } else {
                    // Error occurred
                    vm.refresh_dialog.is_refreshing = false;
                    vm.refresh_dialog.error_message = response.data.message || vm.$t('metadata_refresh_failed');
                }
            })
            .catch(function (error) {
                console.error('Failed to check refresh status:', error);
                vm.refresh_dialog.is_refreshing = false;
                vm.refresh_dialog.error_message = error.response?.data?.message || vm.$t('failed_to_check_refresh_status');
            });
        },
        
        closeRefreshDialog: function() {
            this.refresh_dialog.show = false;
            this.refresh_dialog.is_refreshing = false;
            this.refresh_dialog.status_message = '';
            this.refresh_dialog.error_message = '';
            this.refresh_dialog.job_id = null;
            this.refresh_dialog.feature_id = null;
        },
        
        // features: the features to export, or nothing for all
        exportFeatures: function(features) {
            const not_exported = (features || this.geospatialFeatures).filter(feature => !feature.file_name).map(feature => feature.name);
            if (not_exported.length > 0) {
                alert(this.$t('features_without_file_not_exported') + ': ' + not_exported.join(', '));
            }
            let url = CI.base_url + '/api/geospatial_features/export_metadata/' + this.ProjectID;
            if (features) {
                url += '?feature_ids=' + features.map(feature => feature.id).join(',');
            }
            window.open(url, '_blank');
        },

        sortBy: function(column) {
            this.sort_order = this.sort_by === column && this.sort_order === 'ASC' ? 'DESC' : 'ASC';
            this.sort_by = column;
        },

        sortValue: function(feature, column) {
            let value = feature[column];
            if (column === 'file_size' && !feature.source_file_exists) {
                value = null; // not shown
            }
            if (value === null || value === undefined || value === '') {
                return null;
            }
            return column === 'id' || column === 'file_size' ? Number(value) : String(value);
        },

        batchDelete: function() {
            if (this.selected_features.length === 0) {
                alert(this.$t("select_features_to_delete"));
                return;
            }
            
            if (!confirm(this.$t("confirm_delete") + ' ' + this.selected_features.length + ' ' + this.$t("selected"))) {
                return;
            }
            
            vm = this;
            let deleted_count = 0;
            let errors = [];
            
            // Delete each feature individually
            this.selected_features.forEach(function(feature_id, index) {
                let url = CI.base_url + '/api/geospatial-features/' + feature_id;
                
                axios.delete(url)
                .then(function (response) {
                    deleted_count++;
                    if (deleted_count === vm.selected_features.length) {
                        // All deletions completed
                        vm.loadGeospatialFeatures();
                        vm.selected_features = [];
                        vm.select_all_features = false;
                        
                        if (errors.length > 0) {
                            alert(vm.$t('deleted_features_with_errors', {count: deleted_count, errors: errors.join(', ')}));
                        } else {
                            alert(vm.$t('successfully_deleted_features', {count: deleted_count}));
                        }
                    }
                })
                .catch(function (error) {
                    errors.push(vm.$t('feature_delete_error', {id: feature_id, message: (error.response?.data?.message || vm.$t('delete_failed'))}));
                    deleted_count++;
                    
                    if (deleted_count === vm.selected_features.length) {
                        // All deletions completed (with some errors)
                        vm.loadGeospatialFeatures();
                        vm.selected_features = [];
                        vm.select_all_features = false;
                        
                        if (errors.length > 0) {
                            alert(vm.$t('deleted_features_with_errors', {count: (vm.selected_features.length - errors.length), errors: errors.join(', ')}));
                        } else {
                            alert(vm.$t('successfully_deleted_features', {count: deleted_count}));
                        }
                    }
                });
            });
        },
        
        toggleFeaturesSelection: function() {
            if (this.select_all_features) {
                this.selected_features = this.geospatialFeatures.map(feature => feature.id);
            } else {
                this.selected_features = [];
            }
        },
        
        getFileTypeIcon: function(fileType) {
            const iconMap = {
                'geojson': 'mdi-map-marker-path',
                'shp': 'mdi-map-marker',
                'tiff': 'mdi-image',
                'geotiff': 'mdi-image',
                'tif': 'mdi-image',
                'kml': 'mdi-earth',
                'kmz': 'mdi-earth',
                'gpx': 'mdi-map-marker-path',
                'csv': 'mdi-table',
                'json': 'mdi-code-json',
                'zip': 'mdi-folder-zip',
                'gpkg': 'mdi-database',
                'nc': 'mdi-grid',
                'hdf': 'mdi-grid',
                'hdf5': 'mdi-grid',
                'grib': 'mdi-weather-cloudy',
                'grb': 'mdi-weather-cloudy',
                'jpg': 'mdi-image',
                'jpeg': 'mdi-image',
                'png': 'mdi-image',
                'img': 'mdi-image',
                'ecw': 'mdi-image',
                'sid': 'mdi-image',
                'jp2': 'mdi-image',
                'asc': 'mdi-elevation-rise',
                'dem': 'mdi-elevation-rise',
                'bil': 'mdi-image',
                'bip': 'mdi-image',
                'bsq': 'mdi-image',
                'dt0': 'mdi-elevation-rise',
                'dt1': 'mdi-elevation-rise',
                'dt2': 'mdi-elevation-rise'
            };
            return iconMap[fileType] || 'mdi-file-document';
        },
        
        getFileTypeColor: function(fileType) {
            const colorMap = {
                'geojson': 'green',
                'shp': 'blue',
                'tiff': 'orange',
                'geotiff': 'orange',
                'tif': 'orange',
                'kml': 'red',
                'kmz': 'red',
                'gpx': 'purple',
                'csv': 'teal',
                'json': 'indigo',
                'zip': 'amber',
                'gpkg': 'deep-purple',
                'nc': 'cyan',
                'hdf': 'cyan',
                'hdf5': 'cyan',
                'grib': 'light-blue',
                'grb': 'light-blue',
                'jpg': 'orange',
                'jpeg': 'orange',
                'png': 'orange',
                'img': 'deep-orange',
                'ecw': 'deep-orange',
                'sid': 'deep-orange',
                'jp2': 'orange',
                'asc': 'brown',
                'dem': 'brown',
                'bil': 'orange',
                'bip': 'orange',
                'bsq': 'orange',
                'dt0': 'brown',
                'dt1': 'brown',
                'dt2': 'brown'
            };
            return colorMap[fileType] || 'grey';
        },
        
        getStatusColor: function(status) {
            const colorMap = {
                'pending': 'warning',
                'processing': 'info',
                'completed': 'success',
                'failed': 'error'
            };
            return colorMap[status] || 'grey';
        },
        
        getStatusIcon: function(status) {
            const iconMap = {
                'pending': 'mdi-clock-outline',
                'processing': 'mdi-sync',
                'completed': 'mdi-check-circle',
                'failed': 'mdi-alert-circle'
            };
            return iconMap[status] || 'mdi-help-circle';
        },
        
        formatFileSize: function(bytes) {
            if (bytes === 0) return '0 Bytes';
            const k = 1024;
            const sizes = ['Bytes', 'KB', 'MB', 'GB'];
            const i = Math.floor(Math.log(bytes) / Math.log(k));
            return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
        },
        
        momentDate: function(date) {
            return moment.utc(date).format("YYYY-MM-DD HH:mm:ss");
        }
    },
    computed: {
        geospatialFeatures() {
            return this.$store.state.geospatial_features || [];
        },
        ProjectID() {
            return this.$store.state.project_id;
        },
        ProjectType() {
            return this.$store.state.project_type;
        },
        isGeospatialProject() {
            return this.ProjectType === 'geospatial';
        },
        columns() {
            return [
                { key: 'id', title: this.$t('feature') + '#', width: '100px' },
                { key: 'name', title: this.$t('feature_name') },
                { key: 'file_type', title: this.$t('file_type') },
                { key: 'file_size', title: this.$t('file_size') },
                { key: 'upload_status', title: this.$t('status') },
                { key: 'changed', title: this.$t('modified') }
            ];
        },
        sortedFeatures() {
            const direction = this.sort_order === 'DESC' ? -1 : 1;
            return this.geospatialFeatures.slice().sort((a, b) => {
                const x = this.sortValue(a, this.sort_by);
                const y = this.sortValue(b, this.sort_by);
                let result = 0;
                if (x === null || y === null) {
                    // Empty values are last in both directions
                    result = (x === null) - (y === null);
                } else if (typeof x === 'number') {
                    result = (x - y) * direction;
                } else {
                    result = x.localeCompare(y, undefined, { numeric: true, sensitivity: 'base' }) * direction;
                }
                return result || Number(a.id) - Number(b.id);
            });
        },
        selectedFeatures() {
            return this.geospatialFeatures.filter(feature => this.selected_features.includes(feature.id));
        },
        hasExportableFeatures() {
            const features = this.selectedFeatures.length > 0 ? this.selectedFeatures : this.geospatialFeatures;
            return features.some(feature => feature.file_name);
        },
        isProjectEditable() {
            return this.$store.getters.getUserHasEditAccess;
        }
    },
    template: `
        <div class="geospatial-features-component">
            <div v-if="!isGeospatialProject" class="container-fluid pt-5 mt-5 mb-5 pb-5">
                <v-card>
                    <v-card-title>{{$t("geospatial_features")}}</v-card-title>
                    <v-card-text>
                        <v-alert text outlined color="warning" icon="mdi-alert">
                            {{$t("geospatial_features_only_available_for_geospatial_projects")}}
                        </v-alert>
                    </v-card-text>
                </v-card>
            </div>
            
            <div v-else class="container-fluid pt-5 mt-5 mb-5 pb-5">
                <v-card class="page-card">
                    <div class="page-card-head">
                        <div>
                            <h5 class="page-card-title">{{$t("geospatial_features")}}</h5>
                            <div class="page-card-sub">{{geospatialFeatures.length}} {{$t("features")}}</div>
                        </div>
                        <div class="page-card-actions">
                            <button v-if="selected_features.length>0" 
                                    type="button" 
                                    class="btn btn-sm btn-outline-danger" 
                                    @click="batchDelete">
                                {{$t("delete")}} {{selected_features.length}} {{$t("selected")}}
                            </button>
                            <v-btn class="page-btn"
                                   @click="exportFeatures(selectedFeatures.length > 0 ? selectedFeatures : null)"
                                   :disabled="!hasExportableFeatures"
                                   :title="$t('export_features_hint')"
                                   outlined small>
                                <v-icon small left>mdi-download</v-icon>{{selectedFeatures.length > 0 ? $t("export_selected_features") : $t("export_all_features")}}
                            </v-btn>
                            <v-btn class="page-btn"
                                   :to="'geospatial-features/import'" 
                                   :disabled="!isProjectEditable"
                                   outlined small>
                                <v-icon small left>mdi-upload</v-icon>{{$t("import_files")}}
                            </v-btn>
                        </div>
                    </div>
                    <v-card-text>
                        <div>
                            <table class="table page-table" v-if="geospatialFeatures.length>0">
                                <thead>
                                    <tr>
                                        <th>
                                            <input type="checkbox" 
                                                   v-model="select_all_features" 
                                                   @change="toggleFeaturesSelection" />
                                        </th>
                                        <th v-for="column in columns" :key="column.key" 
                                            :style="{ width: column.width, cursor: 'pointer', whiteSpace: 'nowrap' }"
                                            :aria-sort="sort_by === column.key ? (sort_order === 'ASC' ? 'ascending' : 'descending') : 'none'"
                                            :title="$t('sort_by') + ' ' + column.title"
                                            tabindex="0"
                                            @click="sortBy(column.key)" 
                                            @keydown.enter="sortBy(column.key)">
                                            {{column.title}}
                                            <v-icon x-small :style="{ opacity: sort_by === column.key ? 1 : 0.3 }">{{sort_by !== column.key ? 'mdi-unfold-more-horizontal' : (sort_order === 'ASC' ? 'mdi-arrow-up' : 'mdi-arrow-down')}}</v-icon>
                                        </th>
                                        <th style="width: 50px;">{{$t("actions")}}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="feature in sortedFeatures" :key="feature.id">
                                        <td>
                                            <input type="checkbox" 
                                                   v-model="selected_features" 
                                                   :value="feature.id" />
                                        </td>
                                        <td>
                                            <v-icon small class="page-table-icon">mdi-map-marker-outline</v-icon> 
                                            {{feature.id}}
                                        </td>
                                        <td>
                                            <div class="page-table-link" role="link" tabindex="0"
                                                 @click="editFeature(feature)" @keydown.enter="editFeature(feature)">
                                                {{feature.name}}
                                            </div>
                                            <!-- File name under feature name -->
                                            <div class="text-muted text-small mt-1" v-if="feature.file_name">                                                
                                                {{feature.file_name}}
                                            </div>
                                            <div v-else class="text-muted text-small mt-1">
                                                <v-icon color="grey" small class="mr-1">mdi-file-remove</v-icon>
                                                {{$t("no_file")}}
                                            </div>
                                        </td>
                                        <td>
                                            <v-chip v-if="feature.file_type" 
                                                   :color="getFileTypeColor(feature.file_type)" 
                                                   small outlined>
                                                {{feature.file_type.toUpperCase()}}
                                            </v-chip>
                                        </td>
                                        <td>
                                            <span v-if="feature.source_file_exists && feature.file_size">
                                                {{formatFileSize(feature.file_size)}}
                                            </span>
                                            <span v-else-if="feature.file_name" class="text-muted"
                                                  :title="feature.file_size ? $t('feature_source_not_on_server') + ': ' + formatFileSize(feature.file_size) : $t('refresh_needs_file')">
                                                –
                                            </span>
                                        </td>
                                        <td>
                                            <v-icon v-if="feature.upload_status" 
                                                   :color="getStatusColor(feature.upload_status)" 
                                                   :title="feature.upload_status"
                                                   small>
                                                {{getStatusIcon(feature.upload_status)}}
                                            </v-icon>                                                
                                        </td>
                                        <td>{{momentDate(feature.changed)}}</td>
                                        <td>
                                            <div class="zxaction-buttons-hover">
                                                <v-menu offset-y>
                                                    <template v-slot:activator="{ on, attrs }">
                                                        <v-btn small icon v-on="on" v-bind="attrs" 
                                                               :title="$t('more_options')" 
                                                               color="primary">
                                                            <v-icon>mdi-dots-vertical</v-icon>
                                                        </v-btn>
                                                    </template>
                                                    
                                                    <v-list dense>
                                                        <v-list-item @click="editFeature(feature)">
                                                            <v-list-item-icon>
                                                                <v-icon>mdi-file-edit</v-icon>
                                                            </v-list-item-icon>
                                                            <v-list-item-title>{{$t("edit")}}</v-list-item-title>
                                                        </v-list-item>
                                                        
                                                        <v-list-item :to="'/geospatial-features/' + feature.id + '/characteristics'"
                                                                   :title="$t('view_characteristics')">
                                                            <v-list-item-icon>
                                                                <v-icon>mdi-table</v-icon>
                                                            </v-list-item-icon>
                                                            <v-list-item-title>{{$t("characteristics")}}</v-list-item-title>
                                                        </v-list-item>
                                                        
                                                        <v-list-item v-if="feature.file_name" 
                                                                   :to="'/geospatial-features/' + feature.id + '/view'"
                                                                   :title="$t('view_feature')">
                                                            <v-list-item-icon>
                                                                <v-icon>mdi-eye</v-icon>
                                                            </v-list-item-icon>
                                                            <v-list-item-title>{{$t("view")}}</v-list-item-title>
                                                        </v-list-item>
                                                        
                                                        <v-divider></v-divider>
                                                        
                                                        <v-list-item v-if="feature.file_name" 
                                                                   @click="refreshFeatureMetadata(feature)"
                                                                   :disabled="!isProjectEditable || !feature.source_file_exists"
                                                                   :title="$t('refresh_metadata_from_file')">
                                                            <v-list-item-icon>
                                                                <v-icon :color="feature.source_file_exists ? 'blue' : 'grey'">mdi-refresh</v-icon>
                                                            </v-list-item-icon>
                                                            <v-list-item-content>
                                                                <v-list-item-title :class="{ 'blue--text': feature.source_file_exists }">{{$t("refresh")}}</v-list-item-title>
                                                                <v-list-item-subtitle v-if="!feature.source_file_exists">{{$t("refresh_needs_file")}}</v-list-item-subtitle>
                                                            </v-list-item-content>
                                                        </v-list-item>

                                                        <v-list-item @click="exportFeatures([feature])" :disabled="!feature.file_name">
                                                            <v-list-item-icon>
                                                                <v-icon>mdi-download</v-icon>
                                                            </v-list-item-icon>
                                                            <v-list-item-content>
                                                                <v-list-item-title>{{$t("export_feature")}}</v-list-item-title>
                                                                <v-list-item-subtitle v-if="!feature.file_name">{{$t("no_file")}}</v-list-item-subtitle>
                                                            </v-list-item-content>
                                                        </v-list-item>
                                                        
                                                        <v-divider></v-divider>
                                                        
                                                        <v-list-item @click="deleteFeature(feature)" class="red--text">
                                                            <v-list-item-icon>
                                                                <v-icon color="red">mdi-delete-outline</v-icon>
                                                            </v-list-item-icon>
                                                            <v-list-item-title class="red--text">{{$t("delete")}}</v-list-item-title>
                                                        </v-list-item>
                                                    </v-list>
                                                </v-menu>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                            
                            <div v-if="geospatialFeatures.length === 0" class="text-center mt-5">
                                <v-alert text outlined color="info" icon="mdi-information">
                                    {{$t("no_geospatial_features")}}
                                </v-alert>
                            </div>
                        </div>


                    </v-card-text>
                </v-card>
            </div>

            <!-- Dialog -->
            <v-dialog v-model="dialog.show" width="500" height="300" persistent>
                <v-card>
                    <v-card-title class="text-h5 grey lighten-2">
                        {{dialog.title}}
                    </v-card-title>

                    <v-card-text>
                        <div>
                            <div v-if="dialog.is_loading">{{dialog.loading_message}}</div>
                            <v-app>
                                <v-progress-linear v-if="dialog.is_loading"
                                    indeterminate
                                    color="green">
                                </v-progress-linear>
                            </v-app>

                            <div class="alert alert-success" v-if="dialog.message_success" type="success">
                                {{dialog.message_success}}
                            </div>

                            <div class="alert alert-danger" v-if="dialog.message_error" type="error">
                                {{dialog.message_error}}
                            </div>
                        </div>
                    </v-card-text>

                    <v-card-actions>
                        <v-spacer></v-spacer>
                        <v-btn color="primary" text @click="dialog.show=false" v-if="dialog.is_loading==false">
                            {{$t("close")}}
                        </v-btn>
                    </v-card-actions>
                </v-card>
            </v-dialog>

            <!-- Refresh Metadata Dialog -->
            <v-dialog v-model="refresh_dialog.show" width="600" persistent>
                <v-card>
                    <v-card-title class="text-h5 blue lighten-4">
                        <v-icon left color="blue">mdi-refresh</v-icon>
                        {{$t("refresh_metadata")}}
                    </v-card-title>

                    <v-card-text class="pt-4">
                        <div>
                            <div class="mb-3">
                                <strong>{{$t("feature")}}:</strong> {{refresh_dialog.feature_name}}
                            </div>
                            
                            <!-- Loading State -->
                            <div v-if="refresh_dialog.is_refreshing" class="text-center py-4">
                                <v-progress-circular indeterminate color="blue" size="64"></v-progress-circular>
                                <div class="mt-3 text-body-1">{{refresh_dialog.status_message}}</div>
                            </div>
                            
                            <!-- Success State -->
                            <v-alert v-if="!refresh_dialog.is_refreshing && !refresh_dialog.error_message && refresh_dialog.status_message" 
                                   type="success" 
                                   outlined 
                                   class="mt-3">
                                <div class="d-flex align-center">                                    
                                    <div>{{refresh_dialog.status_message}}</div>
                                </div>
                            </v-alert>
                            
                            <!-- Error State -->
                            <v-alert v-if="refresh_dialog.error_message" 
                                   type="error" 
                                   outlined 
                                   class="mt-3">
                                <div class="d-flex align-center">                                    
                                    <div>
                                        <div class="text-h6">{{$t("error")}}</div>
                                        <div class="mt-2">{{refresh_dialog.error_message}}</div>
                                    </div>
                                </div>
                            </v-alert>
                        </div>
                    </v-card-text>

                    <v-card-actions>
                        <v-spacer></v-spacer>
                        <v-btn color="primary" 
                               text 
                               @click="closeRefreshDialog" 
                               :disabled="refresh_dialog.is_refreshing">
                            {{$t("close")}}
                        </v-btn>
                    </v-card-actions>
                </v-card>
            </v-dialog>
        </div>
    `
});
