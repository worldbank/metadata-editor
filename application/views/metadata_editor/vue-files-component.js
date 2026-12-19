//file manager
Vue.component('file-manager', {
    props: ['index', 'id'],
    data() {
        return {
            files: [],
            errors: '',
            selectedFolderPath: null,  // null = "All files", else folder path (e.g. 'data', 'documentation', '.')
            selectedFiles: [],         // array of file path strings "dir_path/name" for batch actions
            folderInfo: null,
            search: '',
            sortBy: 'name',
            sortDesc: false,
            confirmDialog: { show: false, title: '', message: '', items: [], confirmLabel: '', danger: true, resolve: null },
        }
    }, 
    mounted () {
        this.loadFiles();
    },   
    methods: {
        buildFolderTree(paths) {
            const normalized = paths.filter(p => p !== undefined && p !== null).map(p => (p === '.' || p === '') ? '.' : p);
            const unique = [...new Set(normalized)];
            const pathToNode = {};
            const root = { name: this.$t('Project root') || 'Project root', path: '.', children: [] };
            pathToNode['.'] = root;
            const ensurePath = (path) => {
                if (pathToNode[path]) return pathToNode[path];
                const p = path === '.' ? '' : path;
                const parts = p.split('/').filter(Boolean);
                if (parts.length === 0) return root;
                const parentPath = parts.length === 1 ? '.' : parts.slice(0, -1).join('/');
                const parent = ensurePath(parentPath);
                const node = { name: parts[parts.length - 1], path: path === '.' ? '.' : path, children: [] };
                pathToNode[path] = node;
                parent.children.push(node);
                return node;
            };
            unique.sort().forEach(p => ensurePath(p || '.'));
            root.children.sort((a, b) => (a.name || '').localeCompare(b.name || ''));
            return root;
        },
        flattenFolderTree(node, indent) {
            if (!node) return [];
            indent = indent || 0;
            const list = [];
            if (node.path !== '.' || indent === 0) {
                list.push({ path: node.path, name: node.name, indent });
            }
            (node.children || []).sort((a, b) => (a.name || '').localeCompare(b.name || '')).forEach(c => {
                list.push(...this.flattenFolderTree(c, indent + 1));
            });
            return list;
        },
        selectFolder(path) {
            if (this.selectedFolderPath !== path) this.selectedFiles = [];
            this.selectedFolderPath = path;
        },
        downloadFileUrl(file) {
            const path = (file.dir_path || '') + '/' + file.name;
            return CI.base_url + '/api/files/download/' + this.ProjectID + '?file=' + encodeURIComponent(path);
        },
        fileKey(file) {
            return (file.dir_path || '') + '/' + file.name;
        },
        isSelected(file) {
            return this.selectedFiles.indexOf(this.fileKey(file)) !== -1;
        },
        toggleSelect(file) {
            const key = this.fileKey(file);
            const i = this.selectedFiles.indexOf(key);
            if (i === -1) this.selectedFiles.push(key);
            else this.selectedFiles.splice(i, 1);
        },
        toggleSelectAll() {
            if (this.isAllSelected) {
                const shown = this.selectableFiles.map(f => this.fileKey(f));
                this.selectedFiles = this.selectedFiles.filter(k => shown.indexOf(k) === -1);
            } else {
                const keys = this.selectedFiles.slice();
                this.selectableFiles.forEach(f => { const k = this.fileKey(f); if (keys.indexOf(k) === -1) keys.push(k); });
                this.selectedFiles = keys;
            }
        },
        askConfirm(opts) {
            // in-app confirm dialog; resolves true on confirm, false on cancel
            const vm = this;
            if (vm.confirmDialog.resolve) vm.confirmDialog.resolve(false);
            return new Promise(function(resolve) {
                vm.confirmDialog = Object.assign({
                    show: true,
                    title: '',
                    message: '',
                    items: [],
                    confirmLabel: vm.$t('Delete'),
                    danger: true
                }, opts, { show: true, resolve: resolve });
            });
        },
        closeConfirm(result) {
            const resolve = this.confirmDialog.resolve;
            this.confirmDialog.show = false;
            this.confirmDialog.resolve = null;
            if (resolve) resolve(result);
        },
        batchDelete() {
            const vm = this;
            const toDelete = this.files.filter(f => !f.is_dir && vm.canDelete(f) && vm.selectedFiles.indexOf(vm.fileKey(f)) !== -1);
            const n = toDelete.length;
            if (!n) return;
            this.askConfirm({
                title: 'Delete ' + n + ' ' + (n === 1 ? 'file' : 'files') + '?',
                message: 'These files will be permanently removed from the project folder.',
                items: toDelete.map(f => vm.fileKey(f).replace(/^\.\//, ''))
            }).then(function(ok) {
                if (!ok) return;
                const url = CI.base_url + '/api/files/delete/' + vm.ProjectID;
                let done = 0;
                const next = function() {
                    if (done >= toDelete.length) {
                        vm.selectedFiles = [];
                        vm.loadFiles();
                        return;
                    }
                    const formData = new FormData();
                    formData.append('file', toDelete[done].dir_path + '/' + toDelete[done].name);
                    axios.post(url, formData)
                        .then(function() { done++; next(); })
                        .catch(function(err) { vm.errors = err; });
                };
                next();
            });
        },
        momentDate(date) {
            return moment.utc(date).format("YYYY-MM-DD HH:mm:ss");
        },  
        addFile:function(){
            alert("TODO");
            return;
        },
        deleteFile: function(file){
            const vm = this;
            this.askConfirm({
                title: 'Delete file?',
                message: 'This file will be permanently removed from the project folder.',
                items: [vm.fileKey(file).replace(/^\.\//, '')]
            }).then(function(ok) {
                if (!ok) return;
                let url = CI.base_url + '/api/files/delete/' + vm.ProjectID;
                let formData = new FormData();
                formData.append('file', file.dir_path + '/' + file.name);
                axios.post(url, formData)
                .then(function(){
                    const i = vm.selectedFiles.indexOf(vm.fileKey(file));
                    if (i !== -1) vm.selectedFiles.splice(i, 1);
                    vm.loadFiles();
                })
                .catch(function(response){
                    vm.errors = response;
                });
            });
        },
        importGeospatialMetadata: function(file){
            vm=this;
            let url=CI.base_url + '/api/geospatial/extract_metadata/'+ this.ProjectID;
            let formData=new FormData();
            formData.append('file_path', encodeURIComponent(file.dir_path+'/'+file.name));

            axios.post( url, formData,
            ).then(function(response){
                vm.loadFiles();
            })
            .catch(function(response){
                vm.errors=response;
            });
        },
        loadFiles: function(){
                vm=this;
                let url=CI.base_url + '/api/files/'+ this.ProjectID;
    
                axios.get(url)
                .then(function(response){
                    vm.files=response.data.files;
                    vm.folderInfo=response.data.folder_info || null;
                })
                .catch(function(response){
                    vm.errors=response;
                });
        },
        getFileType: function(filename){
            let parts=filename.split('.');
            let ext=parts[parts.length-1];
            return ext;
        },
        isZip: function(filename){
            let ext=this.getFileType(filename);
            return ext=='zip';
        },
        isData: function(filepath){
            let parts=filepath.split('/');
            //if first part is data, then it is a data file
            return parts[0]=='data';
        },

        isTemporary: function(dir_path){
            return /^(data\/tmp|tmp|_tmp)(\/|$)/.test(dir_path);
        },
        // Same rule as the server: exports in data/tmp can be deleted from locked projects too
        canDelete: function(file){
            if (!this.hasEditPermission) return false;
            return !this.isLocked || /^data\/tmp(\/|$)/.test(file.dir_path);
        },
        canExtract: function(file){
            return this.hasEditPermission && !this.isLocked && this.ProjectType=='geospatial' && this.isZip(file.name);
        },
        folderLabel: function(path){
            if (path === null) return this.$t('All files');
            if (path === '.') return this.$t('Project root');
            return path;
        },
        fileIcon: function(name){
            const ext = (this.getFileExtension(name) || '').toLowerCase();
            if (ext === 'pdf') return 'mdi-file-pdf-box';
            if (['csv','tsv','dta','sav','sas7bdat','xpt','rds','rdata','parquet','xls','xlsx'].includes(ext)) return 'mdi-file-table-outline';
            if (['json','xml','yaml','yml','ddi'].includes(ext)) return 'mdi-file-code-outline';
            if (['png','jpg','jpeg','gif','svg','webp','bmp'].includes(ext)) return 'mdi-file-image-outline';
            if (['tif','tiff','geotiff','shp','geojson','gpkg','kml'].includes(ext)) return 'mdi-map-outline';
            if (['zip','gz','tar','7z'].includes(ext)) return 'mdi-folder-zip-outline';
            if (['doc','docx','txt','md','rtf'].includes(ext)) return 'mdi-file-document-outline';
            return 'mdi-file-outline';
        },
        setSort: function(key){
            if (this.sortBy === key) {
                this.sortDesc = !this.sortDesc;
            } else {
                this.sortBy = key;
                this.sortDesc = key !== 'name';
            }
        },
        sortIcon: function(key){
            if (this.sortBy !== key) return 'mdi-swap-vertical';
            return this.sortDesc ? 'mdi-arrow-down' : 'mdi-arrow-up';
        },
        ariaSort: function(key){
            if (this.sortBy !== key) return 'none';
            return this.sortDesc ? 'descending' : 'ascending';
        },

        isTypeGeospatial: function(fileName){
            let geospatial_types=['shp','tiff','geotiff','tif'];
            let ext=this.getFileExtension(fileName);
            return geospatial_types.includes(ext);
        },
        getFileExtension: function(fileName){
            let parts=fileName.split('.');
            let ext=parts[parts.length-1];
            return ext;
        },        
        extractZip:function(file)
        {
            const vm = this;
            this.askConfirm({
                title: this.$t('extract_zip') + '?',
                message: 'The files in this zip will be extracted into the project folder.',
                items: [vm.fileKey(file).replace(/^\.\//, '')],
                confirmLabel: this.$t('extract_zip'),
                danger: false
            }).then(function(ok) {
                if (!ok) return;
                let url = CI.base_url + '/api/files/unzip/' + vm.ProjectID;
                let formData = new FormData();
                formData.append('file_name', encodeURIComponent(file.dir_path + '/' + file.name));
                axios.post(url, formData)
                .then(function(){
                    vm.loadFiles();
                })
                .catch(function(response){
                    vm.errors = response;
                });
            });
        }
    },
    computed: {
        hasEditPermission() {
            return !!this.$store.state.user_has_edit_permission;
        },
        isLocked() {
            return !!this.$store.getters.getProjectIsLocked;
        },
        // Files are selected only to delete them
        selectableFiles() {
            return this.filesToShow.filter(f => this.canDelete(f));
        },
        ExternalResources()
        {
          return this.$store.state.external_resources;
        },
        ActiveResourceIndex(){
            return this.$route.params.index;
        },
        ProjectID(){
            return this.$store.state.project_id;
        },
        ProjectType(){
            return this.$store.state.project_type;
            },
        uniqueFolderPaths() {
            const paths = this.files.map(f => f.dir_path).filter(Boolean);
            return [...new Set(paths)];
        },
        folderTreeRoot() {
            return this.buildFolderTree(this.uniqueFolderPaths);
        },
        flattenedFolders() {
            const list = [{ path: null, name: this.$t('All files') || 'All files', indent: 0 }];
            list.push(...this.flattenFolderTree(this.folderTreeRoot, 0));
            return list;
        },
        FilesFlatView() {
            return this.files;
        },
        allFiles() {
            return this.files.filter(f => !f.is_dir);
        },
        folderCounts() {
            const counts = {};
            this.allFiles.forEach(f => { counts[f.dir_path] = (counts[f.dir_path] || 0) + 1; });
            return counts;
        },
        totalSizeHuman() {
            if (this.folderInfo && this.folderInfo.folder_size_human) return this.folderInfo.folder_size_human;
            return '';
        },
        filesToShow() {
            let list = this.allFiles;
            if (this.selectedFolderPath !== null) {
                list = list.filter(f => f.dir_path === this.selectedFolderPath);
            }
            const q = (this.search || '').trim().toLowerCase();
            if (q) {
                list = list.filter(f => (f.name || '').toLowerCase().indexOf(q) !== -1);
            }
            const key = this.sortBy;
            const dir = this.sortDesc ? -1 : 1;
            return list.slice().sort((a, b) => {
                let r = 0;
                if (key === 'size') r = (a.size || 0) - (b.size || 0);
                else if (key === 'date') r = String(a.timestamp || '').localeCompare(String(b.timestamp || ''));
                if (r === 0) r = (a.name || '').localeCompare(b.name || '', undefined, { numeric: true, sensitivity: 'base' });
                return r * dir;
            });
        },
        isAllSelected() {
            if (!this.selectableFiles.length) return false;
            return this.selectableFiles.every(f => this.isSelected(f));
        },
        isSomeSelected() {
            return this.filesToShow.some(f => this.isSelected(f));
        },
    },
    template: `
        <div class="file-manager container-fluid pt-5 mt-5">

            <v-card class="page-card">
                <div class="page-card-head">
                    <div>
                        <h5 class="page-card-title">{{$t("file_manager")}}</h5>
                        <div class="page-card-sub">
                            {{ allFiles.length }} {{ allFiles.length === 1 ? 'file' : 'files' }}<template v-if="totalSizeHuman"> · {{ totalSizeHuman }}</template>
                        </div>
                    </div>
                    <div class="page-card-actions">
                        <v-btn v-if="selectedFiles.length > 0" class="page-btn page-btn-danger" small outlined @click="batchDelete">
                            <v-icon small left>mdi-delete-outline</v-icon>
                            {{$t('delete_selected')}} ({{ selectedFiles.length }})
                        </v-btn>
                    </div>
                </div>

                <v-card-text class="page-card-body">

                    <div v-if="errors" class="mb-3">
                        <pre>{{errors}}</pre>
                    </div>

                    <div class="fm-layout">
                        <!-- folders -->
                        <nav class="fm-folders" aria-label="Folders">
                            <button
                                v-for="item in flattenedFolders"
                                :key="item.path === null ? '_all_' : item.path"
                                type="button"
                                class="fm-folder"
                                :class="{ 'is-active': selectedFolderPath === item.path }"
                                :aria-current="selectedFolderPath === item.path ? 'true' : null"
                                :style="{ paddingLeft: (10 + (item.path === null ? 0 : item.indent) * 14) + 'px' }"
                                @click="selectFolder(item.path)"
                            >
                                <v-icon small class="fm-folder-icon">{{ item.path === null ? 'mdi-folder-multiple-outline' : (selectedFolderPath === item.path ? 'mdi-folder-open-outline' : 'mdi-folder-outline') }}</v-icon>
                                <span class="fm-folder-name" :title="folderLabel(item.path)">{{ (item.path === null || item.path === '.') ? folderLabel(item.path) : item.name }}</span>
                                <span v-if="item.path !== null && isTemporary(item.path)" class="fm-tag">{{$t('temporary')}}</span>
                                <span class="fm-folder-count">{{ item.path === null ? allFiles.length : (folderCounts[item.path] || 0) }}</span>
                            </button>
                        </nav>

                        <!-- files -->
                        <div class="fm-main">
                            <div class="fm-toolbar">
                                <div class="fm-toolbar-title">
                                    {{ folderLabel(selectedFolderPath) }}
                                    <span class="page-group-count">{{ filesToShow.length }}</span>
                                </div>
                                <v-text-field
                                    v-model="search"
                                    class="fm-search"
                                    :placeholder="$t('search')"
                                    prepend-inner-icon="mdi-magnify"
                                    clearable
                                    outlined
                                    dense
                                    hide-details
                                    aria-label="Search files by name"
                                ></v-text-field>
                            </div>

                            <table class="table page-table fm-table">
                                <thead>
                                    <tr>
                                        <th class="fm-col-check">
                                            <v-checkbox
                                                :input-value="isAllSelected"
                                                :indeterminate="isSomeSelected && !isAllSelected"
                                                :disabled="selectableFiles.length === 0"
                                                hide-details
                                                dense
                                                aria-label="Select all"
                                                @change="toggleSelectAll"
                                            ></v-checkbox>
                                        </th>
                                        <th :aria-sort="ariaSort('name')">
                                            <button type="button" class="fm-sort" :class="{ 'is-sorted': sortBy === 'name' }" @click="setSort('name')">
                                                {{$t('Name')}} <v-icon x-small>{{ sortIcon('name') }}</v-icon>
                                            </button>
                                        </th>
                                        <th class="fm-col-size" :aria-sort="ariaSort('size')">
                                            <button type="button" class="fm-sort" :class="{ 'is-sorted': sortBy === 'size' }" @click="setSort('size')">
                                                {{$t('Size')}} <v-icon x-small>{{ sortIcon('size') }}</v-icon>
                                            </button>
                                        </th>
                                        <th class="fm-col-date" :aria-sort="ariaSort('date')">
                                            <button type="button" class="fm-sort" :class="{ 'is-sorted': sortBy === 'date' }" @click="setSort('date')">
                                                {{$t('Created')}} <v-icon x-small>{{ sortIcon('date') }}</v-icon>
                                            </button>
                                        </th>
                                        <th class="fm-col-actions"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="file in filesToShow" :key="fileKey(file)" :class="{ 'is-selected': isSelected(file) }">
                                        <td class="fm-col-check">
                                            <v-checkbox
                                                v-if="canDelete(file)"
                                                :input-value="isSelected(file)"
                                                hide-details
                                                dense
                                                :aria-label="'Select ' + file.name"
                                                @change="toggleSelect(file)"
                                            ></v-checkbox>
                                        </td>
                                        <td>
                                            <div class="fm-name">
                                                <v-icon small class="page-table-icon">{{ fileIcon(file.name) }}</v-icon>
                                                <div class="fm-name-text">
                                                    <div class="fm-file-name">{{ file.name }}</div>
                                                    <div v-if="selectedFolderPath === null || isTemporary(file.dir_path)" class="page-table-sub">
                                                        <span v-if="selectedFolderPath === null">{{ folderLabel(file.dir_path) }}</span>
                                                        <span v-if="isTemporary(file.dir_path)" class="fm-tag">{{$t('temporary')}}</span>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="fm-col-size">{{ file.size_human }}</td>
                                        <td class="fm-col-date">{{ momentDate(file.timestamp) }}</td>
                                        <td class="fm-col-actions">
                                            <v-btn v-if="hasEditPermission" icon small :href="downloadFileUrl(file)" :title="$t('download')" :aria-label="$t('download') + ' ' + file.name" target="_blank" rel="noopener">
                                                <v-icon small>mdi-download-outline</v-icon>
                                            </v-btn>
                                            <v-menu v-if="canDelete(file) || canExtract(file)" offset-y left>
                                                <template v-slot:activator="{ on, attrs }">
                                                    <v-btn icon small v-bind="attrs" v-on="on" :title="$t('more_options')" :aria-label="$t('more_options')">
                                                        <v-icon small>mdi-dots-vertical</v-icon>
                                                    </v-btn>
                                                </template>
                                                <v-list dense>
                                                    <v-list-item v-if="canExtract(file)" @click="extractZip(file)">
                                                        <v-list-item-icon><v-icon small>mdi-folder-zip-outline</v-icon></v-list-item-icon>
                                                        <v-list-item-title>{{$t('extract_zip')}}</v-list-item-title>
                                                    </v-list-item>
                                                    <v-list-item v-if="canDelete(file)" class="fm-menu-danger" @click="deleteFile(file)">
                                                        <v-list-item-icon><v-icon small color="red">mdi-delete-outline</v-icon></v-list-item-icon>
                                                        <v-list-item-title class="red--text">{{$t('Delete')}}</v-list-item-title>
                                                    </v-list-item>
                                                </v-list>
                                            </v-menu>
                                        </td>
                                    </tr>
                                    <tr v-if="filesToShow.length === 0">
                                        <td colspan="5" class="fm-empty">
                                            <template v-if="search">No files match "{{ search }}"</template>
                                            <template v-else>{{ selectedFolderPath === null ? $t('no_files_found') : 'No files in this folder' }}</template>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </v-card-text>
            </v-card>

            <v-dialog v-model="confirmDialog.show" max-width="440" content-class="fm-confirm" @input="v => { if (!v) closeConfirm(false) }">
                <v-card class="page-card">
                    <div class="fm-confirm-body">
                        <div class="fm-confirm-title">
                            <v-icon v-if="confirmDialog.danger" class="fm-confirm-icon">mdi-alert-circle-outline</v-icon>
                            {{ confirmDialog.title }}
                        </div>
                        <p class="fm-confirm-message">{{ confirmDialog.message }}</p>
                        <ul v-if="confirmDialog.items && confirmDialog.items.length" class="fm-confirm-list">
                            <li v-for="(it, i) in confirmDialog.items.slice(0, 8)" :key="i">{{ it }}</li>
                            <li v-if="confirmDialog.items.length > 8" class="fm-confirm-more">and {{ confirmDialog.items.length - 8 }} more</li>
                        </ul>
                    </div>
                    <div class="fm-confirm-actions">
                        <v-btn class="page-btn" outlined small @click="closeConfirm(false)">{{$t('cancel')}}</v-btn>
                        <v-btn class="page-btn" :class="confirmDialog.danger ? 'fm-btn-danger' : 'page-btn-primary'" :color="confirmDialog.danger ? 'error' : 'primary'" depressed small @click="closeConfirm(true)">{{ confirmDialog.confirmLabel }}</v-btn>
                    </div>
                </v-card>
            </v-dialog>
        </div>
    `
})
