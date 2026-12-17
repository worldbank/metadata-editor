(function() {
  const translationsJsonBase64 = '<?php echo base64_encode(json_encode(isset($translations) ? $translations : array(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>';
  const translation_messages = {
    default: JSON.parse(atob(translationsJsonBase64))
  };

  const i18n = new VueI18n({
    locale: 'default',
    messages: translation_messages
  });

  const vuetify = new Vuetify({
    theme: {
      themes: {
        light: {
          primary: '#526bc7',
          'primary-dark': '#0c1a4d',
          secondary: '#b0bec5',
          accent: '#8c9eff',
          error: '#b71c1c'
        }
      }
    }
  });

  const siteUrl = (typeof CI !== 'undefined' && CI.site_url) ? CI.site_url : '';
  const baseApiRoot = siteUrl.replace(/\/?$/, '/');

  function createDefaultForm() {
    return {
      uid: '',
      title: '',
      agency: '',
      description: '',
      metadata_options: {
        core_fields: {
          idno: [],
          title: [],
          country: [],
          year_start: [],
          year_end: [],
          attributes: {}
        }
      }
    };
  }

  const schemaApiUrl = baseApiRoot + 'api/schemas';

  function apiErrorText(error, fallback) {
    return (error && error.response && error.response.data && error.response.data.message)
      ? error.response.data.message
      : fallback;
  }

  function formatBytes(bytes) {
    const size = Number(bytes);
    if (!size || size < 0) {
      return '0 B';
    }
    const units = ['B', 'KB', 'MB', 'GB'];
    const index = Math.min(Math.floor(Math.log(size) / Math.log(1024)), units.length - 1);
    const value = size / Math.pow(1024, index);
    return `${index === 0 ? value : value.toFixed(1)} ${units[index]}`;
  }

  const schemaActions = {
    computed: {
      isAdmin() {
        return !!(typeof CI !== 'undefined' && CI.user_info && CI.user_info.is_admin);
      }
    },
    methods: {
      iconSrc(item) {
        if (!item) {
          return null;
        }
        if (typeof item.icon_full_url === 'string' && item.icon_full_url.trim() && !item.icon_full_url.trim().endsWith('/')) {
          return item.icon_full_url.trim();
        }
        if (item.icon_url) {
          if (/^https?:\/\//i.test(item.icon_url) || /^\/\//.test(item.icon_url)) {
            return item.icon_url;
          }
          const baseUrl = (typeof CI !== 'undefined' && CI.base_url) ? CI.base_url : siteUrl;
          const cleaned = item.icon_url.replace(/^\/+/, '');
          return cleaned ? baseUrl.replace(/\/?$/, '/') + cleaned : null;
        }
        return null;
      },
      isCoreSchema(item) {
        return !!(item && Number(item.is_core) === 1);
      },
      isEditable(item) {
        return this.isAdmin && !!item && !this.isCoreSchema(item);
      },
      projectsLabel(count) {
        return count === 1 ? this.$t('schema_used_by_one') : this.$t('schema_used_by', {count: count.toLocaleString()});
      },
      previewUrl(item) {
        return siteUrl.replace(/\/?$/, '/') + 'schemas/preview/' + encodeURIComponent(item.uid);
      },
      previewSchema(item) {
        if (item && item.uid) {
          window.open(this.previewUrl(item), '_blank', 'noopener');
        }
      },
      openApi(item, format) {
        const url = schemaApiUrl + '/openapi/' + encodeURIComponent(item.uid) + (format === 'yaml' ? '?format=yaml' : '');
        window.open(url, '_blank', 'noopener');
      },
      compiledSchema(item) {
        window.open(schemaApiUrl + '/compiled_schema/' + encodeURIComponent(item.uid), '_blank', 'noopener');
      },
      editSchema(item) {
        if (this.isEditable(item)) {
          this.$router.push({ name: 'edit-schema', params: { uid: item.uid } });
        }
      },
      editSchemaMappings(item) {
        if (item) {
          this.$router.push({ name: 'schema-mappings', params: { uid: item.uid } });
        }
      },
      async deleteSchema(item) {
        if (!this.isEditable(item)) {
          return false;
        }
        const title = item.title || item.uid;
        if (item.project_count) {
          this.$alert(this.$t('schema_delete_in_use', {title: title, projects: this.projectsLabel(item.project_count)}), {title: this.$t('schema_cannot_delete'), color: 'info'});
          return false;
        }
        const ok = await PageConfirm.ask({
          title: this.$t('delete_schema_title'),
          message: this.$t('delete_schema_confirm', {title: title}),
          confirmLabel: this.$t('delete'),
          danger: true
        });
        if (!ok) {
          return false;
        }
        try {
          await axios.delete(schemaApiUrl + '/' + encodeURIComponent(item.uid));
          EventBus.$emit('onSuccess', this.$t('schema_deleted'));
          return true;
        } catch (error) {
          const data = error.response && error.response.data;
          const message = data && data.error_code === 'schema_in_use_by_projects'
            ? this.$t('schema_delete_in_use_by_projects')
            : apiErrorText(error, this.$t('schema_delete_failed'));
          this.$alert(message, {color: 'error'});
          return false;
        }
      },
      async regenerateTemplate(item) {
        if (!this.isEditable(item)) {
          return false;
        }
        const ok = await PageConfirm.ask({
          title: this.$t('regenerate_template'),
          message: this.$t('regenerate_template_confirm'),
          confirmLabel: this.$t('regenerate')
        });
        if (!ok) {
          return false;
        }
        try {
          await axios.post(schemaApiUrl + '/regenerate_template/' + encodeURIComponent(item.uid));
          EventBus.$emit('onSuccess', this.$t('schema_template_regenerated'));
          return true;
        } catch (error) {
          this.$alert(apiErrorText(error, this.$t('regenerate_template_failed')), {color: 'error'});
          return false;
        }
      }
    }
  };

  Vue.component('schema-menu-items', {
    template: '#schema-menu-items-template',
    mixins: [schemaActions],
    props: {
      item: {
        type: Object,
        required: true
      },
      showDocumentation: {
        type: Boolean,
        default: true
      }
    },
    methods: {
      async onRegenerate() {
        if (await this.regenerateTemplate(this.item)) {
          this.$emit('changed');
        }
      },
      async onDelete() {
        if (await this.deleteSchema(this.item)) {
          this.$emit('deleted');
        }
      }
    }
  });

  const SchemaList = {
    template: '#schema-list-template',
    mixins: [schemaActions],
    data() {
      return {
        schemas: [],
        loading: false,
        load_error: '',
        menu: false,
        menu_x: 0,
        menu_y: 0,
        menu_item: null
      };
    },
    computed: {
      groups() {
        const byTitle = (a, b) => String(a.title || a.uid).localeCompare(String(b.title || b.uid));
        return [
          {
            kind: 'core',
            title: this.$t('core_schemas'),
            caption: this.$t('core_schemas_caption'),
            items: this.schemas.filter(item => this.isCoreSchema(item)).sort(byTitle)
          },
          {
            kind: 'custom',
            title: this.$t('custom_schemas'),
            caption: this.$t('custom_schemas_caption'),
            items: this.schemas.filter(item => !this.isCoreSchema(item)).sort(byTitle)
          }
        ];
      }
    },
    created() {
      this.loadSchemas();
    },
    methods: {
      loadSchemas() {
        this.loading = true;
        this.load_error = '';

        axios.get(schemaApiUrl)
          .then(response => {
            this.schemas = (response.data && response.data.schemas) ? response.data.schemas : [];
          })
          .catch(error => {
            this.load_error = apiErrorText(error, this.$t('failed_to_load_schemas'));
          })
          .finally(() => {
            this.loading = false;
          });
      },
      detailUrl(item) {
        return '#/schema/' + encodeURIComponent(item.uid);
      },
      openItem(item) {
        this.$router.push({ name: 'schema-detail', params: { uid: item.uid } });
      },
      showMenu(event, item) {
        const rect = event.currentTarget.getBoundingClientRect();
        this.menu = false;
        this.menu_x = rect.right;
        this.menu_y = rect.bottom;
        this.menu_item = item;
        this.$nextTick(() => { this.menu = true; });
      }
    }
  };

  const SCHEMA_DETAIL_TABS = ['overview', 'files', 'templates'];
  const TEMPLATE_KIND_ORDER = { core: 0, custom: 1, generated: 2 };

  const SchemaDetail = {
    template: '#schema-detail-template',
    mixins: [schemaActions],
    props: {
      schemaUid: {
        type: String,
        default: ''
      }
    },
    data() {
      return {
        schema: null,
        loading: true,
        load_error: '',
        files: [],
        files_loading: false,
        files_error: '',
        templates: [],
        templates_loading: false,
        templates_error: ''
      };
    },
    computed: {
      tab() {
        const tab = this.$route.query.tab;
        return SCHEMA_DETAIL_TABS.indexOf(tab) !== -1 ? tab : 'overview';
      },
      tabs() {
        return [
          { kind: 'overview', label: this.$t('overview'), count: null },
          { kind: 'files', label: this.$t('schema_files_label'), count: this.fileCount },
          { kind: 'templates', label: this.$t('templates'), count: this.templates_error ? null : this.schemaTemplates.length }
        ];
      },
      coreFields() {
        return CORE_FIELDS;
      },
      mappedFields() {
        const mappings = this.schema && this.schema.core_field_mappings;
        return (mappings && mappings.fields && typeof mappings.fields === 'object') ? mappings.fields : {};
      },
      mappedAttributes() {
        const mappings = this.schema && this.schema.core_field_mappings;
        return (mappings && Array.isArray(mappings.attributes)) ? mappings.attributes : [];
      },
      fileCount() {
        if (!this.schema) {
          return 0;
        }
        const related = Array.isArray(this.schema.schema_files) ? this.schema.schema_files.length : 0;
        return (this.schema.filename ? 1 : 0) + related;
      },
      typeKeys() {
        if (!this.schema) {
          return [];
        }
        return [this.schema.uid, this.schema.alias].filter(Boolean);
      },
      schemaTemplates() {
        return this.templates
          .filter(item => this.typeKeys.indexOf(item.data_type) !== -1)
          .sort((a, b) => (b.default ? 1 : 0) - (a.default ? 1 : 0)
            || TEMPLATE_KIND_ORDER[this.templateKind(a)] - TEMPLATE_KIND_ORDER[this.templateKind(b)]
            || String(a.name).localeCompare(String(b.name)));
      },
      defaultTemplate() {
        return this.schemaTemplates.find(item => item.default) || null;
      },
      mappingsLabel() {
        if (!this.isAdmin) {
          return this.$t('view_mappings');
        }
        return this.isCoreSchema(this.schema) ? this.$t('core_field_mappings') : this.$t('edit_core_mappings');
      },
      downloadAllUrl() {
        return schemaApiUrl + '/download/' + encodeURIComponent(this.schemaUid);
      }
    },
    watch: {
      schemaUid(newVal, oldVal) {
        if (newVal && newVal !== oldVal) {
          this.load();
        }
      }
    },
    created() {
      this.load();
    },
    methods: {
      load() {
        this.loading = true;
        this.load_error = '';

        axios.get(schemaApiUrl + '/detail/' + encodeURIComponent(this.schemaUid))
          .then(response => {
            if (!response.data || !response.data.schema) {
              throw new Error(this.$t('schema_not_found'));
            }
            this.schema = response.data.schema;
            this.loadFiles();
            this.loadTemplates();
          })
          .catch(error => {
            this.schema = null;
            this.load_error = apiErrorText(error, (error && error.message) || this.$t('failed_to_load_schema'));
          })
          .finally(() => {
            this.loading = false;
          });
      },
      loadFiles() {
        this.files_loading = true;
        this.files_error = '';

        axios.get(schemaApiUrl + '/files/' + encodeURIComponent(this.schemaUid))
          .then(response => {
            const files = (response.data && Array.isArray(response.data.files)) ? response.data.files : [];
            this.files = files.slice().sort((a, b) => (b.is_main ? 1 : 0) - (a.is_main ? 1 : 0));
          })
          .catch(error => {
            this.files = [];
            this.files_error = apiErrorText(error, this.$t('failed_to_load_schema_files'));
          })
          .finally(() => {
            this.files_loading = false;
          });
      },
      loadTemplates() {
        this.templates_loading = true;
        this.templates_error = '';

        axios.get(baseApiRoot + 'api/templates')
          .then(response => {
            const result = (response.data && response.data.templates) ? response.data.templates : {};
            this.templates = [].concat(result.core || [], result.custom || []);
          })
          .catch(error => {
            this.templates = [];
            this.templates_error = apiErrorText(error, this.$t('failed_to_load_templates'));
          })
          .finally(() => {
            this.templates_loading = false;
          });
      },
      openTab(kind) {
        if (kind === this.tab) {
          return;
        }
        const query = Object.assign({}, this.$route.query);
        if (kind === 'overview') {
          delete query.tab;
        } else {
          query.tab = kind;
        }
        this.$router.replace({ query: query });
      },
      lockedPaths(key) {
        const paths = this.mappedFields[key];
        return Array.isArray(paths) ? paths.filter(item => item && item.path) : [];
      },
      templateKind(item) {
        if (item.template_type === 'core') {
          return 'core';
        }
        return (item.is_generated || item.template_type === 'generated') ? 'generated' : 'custom';
      },
      templateUrl(item) {
        return siteUrl.replace(/\/?$/, '/') + 'templates/edit/' + encodeURIComponent(item.uid);
      },
      formatBytes(bytes) {
        return formatBytes(bytes);
      },
      dateLabel(timestamp) {
        const value = Number(timestamp);
        return value ? new Date(value * 1000).toLocaleDateString() : '';
      },
      afterDelete() {
        this.$router.push({ name: 'schemas-list' });
      }
    }
  };

  const SchemaForm = {
    template: '#schema-create-template',
    props: {
      mode: {
        type: String,
        default: 'create'
      },
      schemaUid: {
        type: String,
        default: ''
      }
    },
    data() {
      return {
        form: createDefaultForm(),
        uploading: false,
        mainFile: null,
        associatedFiles: [],
        touched: { uid: false, title: false },
        submitted: false,
        initializing: false,
        currentSchema: null,
        fileManifest: [],
        fileManifestLoading: false,
        deletingFiles: {},
        pendingUploadLoading: false,
        formErrorMessage: '',
        uploadErrorMessage: '',
        reservedRootProperties: []
      };
    },
    computed: {
      baseApiUrl() {
        return baseApiRoot + 'api/schemas';
      },
      backRoute() {
        return (!this.isCreate && this.schemaUid)
          ? { name: 'schema-detail', params: { uid: this.schemaUid } }
          : { name: 'schemas-list' };
      },
      backLabel() {
        return this.isCreate ? this.$t('back_to_schemas') : this.$t('back_to_schema');
      },
      isCreate() {
        return this.mode !== 'edit';
      },
      formTitle() {
        return this.isCreate ? this.$t('add_custom_schema') : this.$t('edit_schema');
      },
      submitButtonText() {
        return this.$t('save');
      },
      uidError() {
        if (!this.isCreate) {
          return '';
        }
        const value = (this.form.uid || '').trim();
        if (!value) {
          return (this.touched.uid || this.submitted) ? this.$t('required') : '';
        }
        if (!/^[a-zA-Z0-9_-]{3,64}$/.test(value)) {
          return (this.touched.uid || this.submitted || value.length > 64) ? this.$t('invalid_uid') : '';
        }
        return '';
      },
      titleError() {
        if ((this.form.title || '').trim()) {
          return '';
        }
        return (this.touched.title || this.submitted) ? this.$t('required') : '';
      },
      hasErrors() {
        const uid = (this.form.uid || '').trim();
        const uidInvalid = this.isCreate && !/^[a-zA-Z0-9_-]{3,64}$/.test(uid);
        return uidInvalid || !(this.form.title || '').trim();
      },
      isSaveDisabled() {
        if (this.uploading || this.pendingUploadLoading) {
          return true;
        }

        if (this.isCreate) {
          return !this.mainFile;
        }

        return false;
      },
      existingMainFile() {
        if (!this.currentSchema || !this.currentSchema.filename) {
          return null;
        }

        const mainFilename = this.currentSchema.filename;
        let entry = null;

        if (Array.isArray(this.fileManifest) && this.fileManifest.length) {
          entry = this.fileManifest.find(file =>
            file && file.filename === mainFilename
          );
        }

        const schemaUid = this.currentSchema.uid || this.schemaUid || this.form.uid;
        const downloadUrl = entry && entry.download_url
          ? entry.download_url
          : (schemaUid
            ? siteUrl.replace(/\/?$/, '/') + 'api/schemas/file/' + encodeURIComponent(schemaUid) + '/' + encodeURIComponent(mainFilename)
            : null);

        return {
          key: 'existing-' + mainFilename,
          name: mainFilename,
          size: entry ? entry.size : null,
          download_url: downloadUrl,
          manifest: entry || null
        };
      },
      mainFileRows() {
        const rows = [];
        const existing = this.existingMainFile;

        if (existing) {
          rows.push({
            key: existing.key,
            type: 'existing',
            name: existing.name,
            size: existing.size,
            download_url: existing.download_url,
            manifest: existing.manifest || null
          });
        }

        if (this.mainFile) {
          rows.push({
            key: 'staged-' + this.mainFile.id,
            type: 'staged',
            name: this.mainFile.name,
            size: this.mainFile.size
          });
        }

        return rows;
      },
      existingAssociatedFiles() {
        if (!Array.isArray(this.fileManifest) || !this.fileManifest.length) {
          return [];
        }

        return this.fileManifest
          .filter(file => file && !file.is_main)
          .map(file => ({
            key: 'existing-associated-' + file.filename,
            name: file.filename,
            size: file.size,
            download_url: file.download_url || null,
            manifest: file
          }));
      },
      associatedFileRows() {
        const rows = [];

        this.existingAssociatedFiles.forEach(item => {
          rows.push({
            key: item.key,
            type: 'existing',
            name: item.name,
            size: item.size,
            download_url: item.download_url,
            manifest: item.manifest
          });
        });

        (this.associatedFiles || []).forEach(file => {
          rows.push({
            key: 'staged-associated-' + file.id,
            type: 'staged',
            name: file.name,
            size: file.size,
            staged: file
          });
        });

        return rows;
      },
    },
    watch: {
      schemaUid(newVal, oldVal) {
        if (!this.isCreate && newVal !== oldVal) {
          this.initializeForm();
        }
      },
      mode() {
        this.initializeForm();
      },
      'form.uid'(val) {
        if (!this.isCreate) {
          return;
        }
        if (typeof val !== 'string') {
          return;
        }
        const trimmed = val.trim();
        const sanitized = trimmed.replace(/[^a-zA-Z0-9_-]/g, '');
        if (sanitized !== this.form.uid) {
          this.form.uid = sanitized;
        }
      }
    },
    created() {
      this.initializeForm();
    },
    methods: {
      defaultForm() {
        return createDefaultForm();
      },
      initializeForm() {
        this.uploading = false;
        this.formErrorMessage = '';
        this.uploadErrorMessage = '';
        this.touched = { uid: false, title: false };
        this.submitted = false;
        this.mainFile = null;
        this.associatedFiles = [];
        this.form = this.defaultForm();
        this.fileManifest = [];
        this.fileManifestLoading = false;
        this.deletingFiles = {};
        this.pendingUploadLoading = false;
        this.reservedRootProperties = [];
        if (this.isCreate) {
          this.initializing = false;
          this.currentSchema = null;
          return;
        }

        if (!this.schemaUid) {
          this.$router.push({ name: 'schemas-list' });
          return;
        }

        this.initializing = true;
        this.loadSchema();
      },
      normalizeMetadataOptions(options) {
        const defaults = {
          core_fields: {
            idno: [],
            title: [],
            country: [],
            year_start: [],
            year_end: [],
            attributes: {}
          }
        };

        if (!options || typeof options !== 'object') {
          return JSON.parse(JSON.stringify(defaults));
        }

        const normalized = Object.assign({}, defaults, options);
        if (!normalized.core_fields || typeof normalized.core_fields !== 'object') {
          normalized.core_fields = Object.assign({}, defaults.core_fields);
        } else {
          // Normalize simple array fields (idno, title, country, year_start, year_end)
          normalized.core_fields = Object.assign({}, defaults.core_fields, normalized.core_fields);
          ['idno', 'title', 'country', 'year_start', 'year_end'].forEach(field => {
            const value = normalized.core_fields[field];
            if (Array.isArray(value)) {
              // Filter out empty strings
              normalized.core_fields[field] = value.filter(v => v && v !== '');
            } else if (value && typeof value === 'string' && value !== '') {
              normalized.core_fields[field] = [value];
            } else {
              normalized.core_fields[field] = [];
            }
          });
          
          // Normalize attributes (object with key/value pairs)
          if (normalized.core_fields.attributes) {
            if (typeof normalized.core_fields.attributes === 'object' && !Array.isArray(normalized.core_fields.attributes)) {
              // Filter out empty keys and values
              const attrs = {};
              Object.keys(normalized.core_fields.attributes).forEach(key => {
                const val = normalized.core_fields.attributes[key];
                if (key && key !== '' && val && typeof val === 'string' && val !== '') {
                  attrs[key] = val;
                }
              });
              normalized.core_fields.attributes = attrs;
            } else {
              normalized.core_fields.attributes = {};
            }
          } else {
            normalized.core_fields.attributes = {};
          }
        }

        return normalized;
      },
      loadSchema() {
        axios.get(this.baseApiUrl + '/detail/' + encodeURIComponent(this.schemaUid))
          .then(response => {
            if (!response.data || !response.data.schema) {
              throw new Error('Schema not found');
            }

            const schema = response.data.schema;

            if (Number(schema.is_core) === 1) {
              this.$alert(this.$t('core_schema_edit_forbidden'), { color: 'error' });
              this.$router.push({ name: 'schemas-list' });
              return;
            }

            this.currentSchema = schema;
            this.applySchemaValidation(schema);
            this.form.uid = schema.uid || '';
            this.form.title = schema.title || '';
            this.form.agency = schema.agency || '';
            this.form.description = schema.description || '';
            this.form.metadata_options = this.normalizeMetadataOptions(schema.metadata_options || {});
            this.loadFiles();
          })
          .catch(error => {
            const message = (error.response && error.response.data && error.response.data.message)
              ? error.response.data.message
              : 'Failed to load schema';
            this.$alert(message, { color: 'error' });
            this.$router.push({ name: 'schemas-list' });
          })
          .finally(() => {
            this.initializing = false;
          });
      },
      applySchemaValidation(schema) {
        if (!schema || typeof schema !== 'object') {
          this.reservedRootProperties = [];
          return;
        }
        this.reservedRootProperties = Array.isArray(schema.reserved_root_properties)
          ? schema.reserved_root_properties.slice()
          : [];
      },
      loadFiles() {
        if (this.isCreate || !this.schemaUid) {
          this.fileManifest = [];
          return Promise.resolve();
        }
        this.fileManifestLoading = true;
        return axios.get(this.baseApiUrl + '/files/' + encodeURIComponent(this.schemaUid))
          .then(response => {
            this.fileManifest = (response.data && response.data.files) ? response.data.files : [];

            const schemaFromFiles = response.data && response.data.schema ? response.data.schema : null;
            if (schemaFromFiles) {
              const mergedSchema = Object.assign({}, this.currentSchema || {}, schemaFromFiles);
              if ((!mergedSchema.filename || mergedSchema.filename === '') && this.currentSchema && this.currentSchema.filename) {
                mergedSchema.filename = this.currentSchema.filename;
              }
              this.currentSchema = mergedSchema;
            }

            if (this.currentSchema && this.currentSchema.filename) {
              this.fileManifest = this.fileManifest.map(file => {
                if (file && file.filename === this.currentSchema.filename) {
                  return Object.assign({}, file, { is_main: true });
                }
                return file;
              });
            }
          })
          .catch(error => {
            const message = (error.response && error.response.data && error.response.data.message)
              ? error.response.data.message
              : this.$t('failed_to_load_schema_files');
            this.$alert(message, { color: 'error' });
          })
          .finally(() => {
            this.fileManifestLoading = false;
          });
      },
      handleMainFileSelection(event) {
        const file = event.target.files && event.target.files.length ? event.target.files[0] : null;
        if (!file) {
          return;
        }

        this.mainFile = {
          id: `${file.name}-${file.lastModified}-${Math.random().toString(36).slice(2, 8)}`,
          file,
          name: file.name,
          size: file.size,
          lastModified: file.lastModified
        };

        if (event.target) {
          event.target.value = '';
        }
      },
      removeMainFile() {
        this.mainFile = null;
      },
      handleAssociatedFilesSelection(event) {
        const files = event.target.files ? Array.from(event.target.files) : [];
        if (!files.length) {
          return;
        }

        const additions = files.map(file => ({
          id: `${file.name}-${file.lastModified}-${Math.random().toString(36).slice(2, 8)}`,
          file,
          name: file.name,
          size: file.size,
          lastModified: file.lastModified
        }));

        this.associatedFiles = this.associatedFiles.concat(additions);

        if (event.target) {
          event.target.value = '';
        }
      },
      removeAssociatedFile(item) {
        this.associatedFiles = this.associatedFiles.filter(file => file.id !== item.id);
      },
      clearAssociatedFiles() {
        this.associatedFiles = [];
      },
      clearStagedUploads() {
        this.mainFile = null;
        this.associatedFiles = [];
      },
      submit() {
        if (this.initializing) {
          return;
        }

        this.formErrorMessage = '';
        this.submitted = true;

        if (this.hasErrors) {
          return;
        }

        if (this.isCreate) {
          if (!this.mainFile) {
            this.formErrorMessage = this.$t('main_schema_required');
            return;
          }
          this.createSchema();
          return;
        }

        this.updateSchema();
      },
      createSchema() {
        const mainItem = this.mainFile;
        if (!mainItem) {
          this.formErrorMessage = this.$t('main_schema_required');
          return;
        }

        const relatedItems = this.associatedFiles || [];

        this.uploading = true;
        const formData = new FormData();
        formData.append('uid', this.form.uid.trim());
        formData.append('title', this.form.title.trim());
        formData.append('agency', (this.form.agency || '').trim());
        formData.append('description', this.form.description);
        formData.append('metadata_options', JSON.stringify(this.form.metadata_options || {}));
        formData.append('main_schema', mainItem.file);

        relatedItems.forEach((item, index) => {
          formData.append(`schema_files[${index}]`, item.file);
        });

        axios.post(this.baseApiUrl, formData, {
            headers: { 'Content-Type': 'multipart/form-data' }
          })
          .then(() => {
            this.mainFile = null;
            this.associatedFiles = [];
            this.formErrorMessage = '';
            this.$router.push({ name: 'schemas-list' });
            EventBus.$emit('onSuccess', this.$t('schema_created'));
          })
          .catch(error => {
            this.formErrorMessage = (error.response && error.response.data && error.response.data.message)
              ? error.response.data.message
              : this.$t('schema_create_failed');
          })
          .finally(() => {
            this.uploading = false;
          });
      },
      async updateSchema() {
        this.uploading = true;
        const targetUid = this.schemaUid || this.form.uid;

        try {
          const formData = new FormData();
          formData.append('title', this.form.title.trim());
          formData.append('agency', (this.form.agency || '').trim());
          formData.append('description', this.form.description);
          formData.append('metadata_options', JSON.stringify(this.form.metadata_options || {}));

          await axios.post(this.baseApiUrl + '/update/' + encodeURIComponent(targetUid), formData);

          const hasMain = !!this.mainFile;
          const hasAssociated = this.associatedFiles.length > 0;

          if (hasMain || hasAssociated) {
            if (hasMain) {
              const replaceForm = new FormData();
              replaceForm.append('mode', 'replace_main');
              replaceForm.append('main_schema', this.mainFile.file);
              const response = await axios.post(this.baseApiUrl + '/files/' + encodeURIComponent(targetUid), replaceForm, {
                headers: { 'Content-Type': 'multipart/form-data' }
              });
              if (response.data && response.data.schema) {
                this.currentSchema = Object.assign({}, this.currentSchema, response.data.schema);
              }
              if (response.data && response.data.files) {
                this.fileManifest = response.data.files;
              }
            }

            if (hasAssociated) {
              const relatedForm = new FormData();
              relatedForm.append('mode', 'add_related');
              this.associatedFiles.forEach((item, index) => {
                relatedForm.append(`schema_files[${index}]`, item.file);
              });
              const response = await axios.post(this.baseApiUrl + '/files/' + encodeURIComponent(targetUid), relatedForm, {
                headers: { 'Content-Type': 'multipart/form-data' }
              });
              if (response.data && response.data.schema) {
                this.currentSchema = Object.assign({}, this.currentSchema, response.data.schema);
              }
              if (response.data && response.data.files) {
                this.fileManifest = response.data.files;
              }
            }

            this.mainFile = null;
            this.associatedFiles = [];
            await this.loadFiles();
          }

          this.formErrorMessage = '';
          this.$router.push(this.backRoute);
          EventBus.$emit('onSuccess', this.$t('schema_updated'));
        } catch (error) {
          this.formErrorMessage = (error.response && error.response.data && error.response.data.message)
            ? error.response.data.message
            : this.$t('schema_update_failed');
        } finally {
          this.uploading = false;
        }
      },
      async uploadSelectedFiles(options = { silentSuccess: false }) {
        if (!this.schemaUid) {
          return;
        }

        const hasMain = !!this.mainFile;
        const hasAssociated = this.associatedFiles.length > 0;

        if (!hasMain && !hasAssociated) {
          return;
        }

        this.uploadErrorMessage = '';

        this.pendingUploadLoading = true;

        try {
          if (hasMain) {
            const replaceForm = new FormData();
            replaceForm.append('mode', 'replace_main');
            replaceForm.append('main_schema', this.mainFile.file);
            const response = await axios.post(this.baseApiUrl + '/files/' + encodeURIComponent(this.schemaUid), replaceForm, {
              headers: { 'Content-Type': 'multipart/form-data' }
            });
            if (response.data && response.data.schema) {
              this.currentSchema = response.data.schema;
              this.applySchemaValidation(response.data.schema);
            }
            if (response.data && response.data.files) {
              this.fileManifest = response.data.files;
            }
          }

          if (hasAssociated) {
            const relatedForm = new FormData();
            relatedForm.append('mode', 'add_related');
            this.associatedFiles.forEach((item, index) => {
              relatedForm.append(`schema_files[${index}]`, item.file);
            });
            const response = await axios.post(this.baseApiUrl + '/files/' + encodeURIComponent(this.schemaUid), relatedForm, {
              headers: { 'Content-Type': 'multipart/form-data' }
            });
            if (response.data && response.data.schema) {
              this.currentSchema = response.data.schema;
              this.applySchemaValidation(response.data.schema);
            }
            if (response.data && response.data.files) {
              this.fileManifest = response.data.files;
            }
          }

          if (!options.silentSuccess) {
            this.$alert(this.$t('schema_files_updated'), { color: 'success' });
          }
          this.mainFile = null;
          this.associatedFiles = [];
          await this.loadFiles();
        } catch (error) {
          const message = (error.response && error.response.data && error.response.data.message)
            ? error.response.data.message
            : this.$t('schema_file_update_failed');
          this.uploadErrorMessage = message;
          this.$alert(message, { color: 'error' });
        } finally {
          this.pendingUploadLoading = false;
        }
      },
      async deleteSchemaFile(file) {
        if (!file || !file.filename) {
          return;
        }
        const ok = await PageConfirm.ask({
          title: this.$t('delete_file'),
          message: this.$t('delete_schema_file_confirm', { filename: file.filename }),
          confirmLabel: this.$t('delete'),
          danger: true
        });
        if (!ok) {
          return;
        }
        this.$set(this.deletingFiles, file.filename, true);
        try {
          const response = await axios.delete(this.baseApiUrl + '/files/' + encodeURIComponent(this.schemaUid), {
            params: { filename: file.filename }
          });
          if (response.data && response.data.schema) {
            this.currentSchema = response.data.schema;
          }
          if (response.data && response.data.files) {
            this.fileManifest = response.data.files;
          }
          EventBus.$emit('onSuccess', this.$t('schema_file_deleted'));
        } catch (error) {
          this.$alert((error.response && error.response.data && error.response.data.message)
            ? error.response.data.message
            : this.$t('schema_file_update_failed'), { color: 'error' });
        } finally {
          this.$set(this.deletingFiles, file.filename, false);
        }
      },
      isDeletingFile(filename) {
        return !!this.deletingFiles[filename];
      },
      formatFileSize(size) {
        if (size === null || size === undefined) {
          return '—';
        }
        if (size === 0) {
          return '0 B';
        }
        const units = ['B', 'KB', 'MB', 'GB', 'TB'];
        const index = Math.floor(Math.log(size) / Math.log(1024));
        const value = size / Math.pow(1024, index);
        return `${index === 0 ? value : value.toFixed(1)} ${units[index]}`;
      },
      cancel() {
        this.$router.push(this.backRoute);
      }
    }
  };

  const CORE_FIELDS = [
    { key: 'idno', label: 'core_field_label_idno', required: true },
    { key: 'title', label: 'core_field_label_title', required: true },
    { key: 'country', label: 'core_field_label_country', required: false },
    { key: 'year_start', label: 'core_field_label_year_start', required: false, rule: 'year_start_rule' },
    { key: 'year_end', label: 'core_field_label_year_end', required: false, rule: 'year_end_rule' }
  ];

  let attributeRowId = 0;

  function toPathList(value) {
    if (Array.isArray(value)) {
      return value.filter(item => typeof item === 'string' && item !== '');
    }
    return (typeof value === 'string' && value !== '') ? [value] : [];
  }

  const SchemaMappings = {
    template: '#schema-mapping-template',
    props: {
      schemaUid: {
        type: String,
        default: ''
      }
    },
    data() {
      return {
        loading: false,
        saving: false,
        form: { core_fields: {} },
        attributes: [],
        formErrorMessage: '',
        currentSchema: null,
        metadataOptions: {},
        schemaTitle: '',
        fieldOptions: [],
        fieldsLoading: false,
        isCore: false,
        mappedFields: {},
        builtinAttributes: []
      };
    },
    computed: {
      baseApiUrl() {
        return baseApiRoot + 'api/schemas';
      },
      backRoute() {
        return { name: 'schema-detail', params: { uid: this.schemaUid } };
      },
      coreFields() {
        return CORE_FIELDS;
      },
      canEdit() {
        return !!(typeof CI !== 'undefined' && CI.user_info && CI.user_info.is_admin);
      },
      coreFieldsLocked() {
        return this.isCore || !this.canEdit;
      }
    },
    watch: {
      schemaUid(newVal, oldVal) {
        if (newVal && newVal !== oldVal) {
          this.initialize();
        }
      }
    },
    created() {
      this.initialize();
    },
    methods: {
      emptyCoreFields() {
        const fields = {};
        CORE_FIELDS.forEach(field => { fields[field.key] = []; });
        return fields;
      },
      initialize() {
        this.loading = true;
        this.saving = false;
        this.formErrorMessage = '';
        this.form = { core_fields: this.emptyCoreFields() };
        this.attributes = [];
        this.metadataOptions = {};
        this.currentSchema = null;
        this.schemaTitle = '';
        this.fieldOptions = [];
        this.fieldsLoading = false;
        this.isCore = false;
        this.mappedFields = {};
        this.builtinAttributes = [];

        this.fetchSchema()
          .then(() => {
            this.loading = false;
            return this.canEdit ? this.fetchFields() : null;
          })
          .catch(() => {})
          .finally(() => {
            this.loading = false;
          });
      },
      applyMappings(options) {
        const coreFields = (options && options.core_fields && typeof options.core_fields === 'object') ? options.core_fields : {};
        const fields = this.emptyCoreFields();
        CORE_FIELDS.forEach(field => {
          fields[field.key] = toPathList(coreFields[field.key]);
        });
        this.form = { core_fields: fields };

        const attributes = (coreFields.attributes && typeof coreFields.attributes === 'object' && !Array.isArray(coreFields.attributes))
          ? coreFields.attributes
          : {};
        const builtinKeys = this.builtinAttributes.map(item => item.key);
        this.attributes = Object.keys(attributes).filter(key => !builtinKeys.includes(key)).map(key => ({
          id: ++attributeRowId,
          key: key,
          field: toPathList(attributes[key])[0] || ''
        }));
      },
      fetchSchema() {
        if (!this.schemaUid) {
          this.$router.push({ name: 'schemas-list' });
          return Promise.reject(new Error('missing uid'));
        }

        return axios.get(this.baseApiUrl + '/detail/' + encodeURIComponent(this.schemaUid))
          .then(response => {
            if (!response.data || !response.data.schema) {
              throw new Error(this.$t('schema_not_found'));
            }
            const schema = response.data.schema;
            const mappings = (schema.core_field_mappings && typeof schema.core_field_mappings === 'object') ? schema.core_field_mappings : {};
            this.isCore = Number(schema.is_core) === 1;
            this.mappedFields = (mappings.fields && typeof mappings.fields === 'object') ? mappings.fields : {};
            this.builtinAttributes = (Array.isArray(mappings.attributes) ? mappings.attributes : [])
              .filter(item => item && item.source === 'builtin');
            this.currentSchema = schema;
            this.schemaTitle = schema.title || schema.uid || '';
            this.metadataOptions = (schema.metadata_options && typeof schema.metadata_options === 'object') ? schema.metadata_options : {};
            this.applyMappings(this.metadataOptions);
          })
          .catch(error => {
            const message = (error.response && error.response.data && error.response.data.message)
              ? error.response.data.message
              : this.$t('failed_to_load_schema');
            this.$alert(message, { color: 'error' });
            this.$router.push({ name: 'schemas-list' });
            throw error;
          });
      },
      fetchFields() {
        this.fieldsLoading = true;

        return axios.get(this.baseApiUrl + '/fields/' + encodeURIComponent(this.schemaUid), {
          params: { format: 'dotted' }
        })
          .then(response => {
            const fields = (response.data && Array.isArray(response.data.fields)) ? response.data.fields : [];
            const primitiveTypes = ['string', 'number', 'integer', 'boolean', 'null'];
            const isPrimitive = (type) => {
              if (typeof type === 'string') {
                return primitiveTypes.includes(type);
              }
              if (Array.isArray(type)) {
                return !type.includes('object') && !type.includes('array') && type.some(t => primitiveTypes.includes(t));
              }
              return false;
            };

            const paths = fields
              .filter(field => field && (field.key || field.path) && isPrimitive(field.type))
              .map(field => field.key || field.path);

            // keep saved paths selectable even if the schema no longer lists them
            CORE_FIELDS.forEach(field => {
              (this.form.core_fields[field.key] || []).forEach(path => paths.push(path));
            });
            this.attributes.forEach(row => { if (row.field) { paths.push(row.field); } });

            this.fieldOptions = paths
              .filter((value, index, self) => self.indexOf(value) === index)
              .sort();
          })
          .catch(error => {
            this.formErrorMessage = (error.response && error.response.data && error.response.data.message)
              ? error.response.data.message
              : this.$t('schema_fields_load_failed');
          })
          .finally(() => {
            this.fieldsLoading = false;
          });
      },
      lockedPaths(key) {
        const paths = this.mappedFields[key];
        return Array.isArray(paths) ? paths.filter(item => item && item.path) : [];
      },
      addAttribute() {
        this.attributes.push({ id: ++attributeRowId, key: '', field: '' });
      },
      removeAttribute(index) {
        this.attributes.splice(index, 1);
      },
      attributeError(row, index) {
        const key = (row.key || '').trim();
        if (!key) {
          return row.field ? this.$t('attribute_key_required') : '';
        }
        if (this.builtinAttributes.some(item => item.key === key)) {
          return this.$t('attribute_key_builtin');
        }
        const duplicate = this.attributes.some((other, otherIndex) => otherIndex < index && (other.key || '').trim() === key);
        return duplicate ? this.$t('attribute_key_exists') : '';
      },
      cancel() {
        this.$router.push(this.backRoute);
      },
      submit() {
        if (this.loading || this.saving) {
          return;
        }
        this.formErrorMessage = '';

        const schema = this.currentSchema || {};
        if (!schema.title) {
          this.formErrorMessage = this.$t('schema_title_required');
          return;
        }

        const missing = this.isCore ? [] : CORE_FIELDS.filter(field => field.required && !(this.form.core_fields[field.key] || []).length);
        if (missing.length) {
          this.formErrorMessage = this.$t('core_fields_required', { fields: missing.map(field => this.$t(field.label)).join(', ') });
          return;
        }

        if (this.attributes.some((row, index) => this.attributeError(row, index))) {
          this.formErrorMessage = this.$t('fix_attribute_errors');
          return;
        }

        const metadataOptions = JSON.parse(JSON.stringify(this.metadataOptions || {}));
        const coreFields = (metadataOptions.core_fields && typeof metadataOptions.core_fields === 'object' && !Array.isArray(metadataOptions.core_fields))
          ? metadataOptions.core_fields
          : {};

        if (!this.isCore) {
          CORE_FIELDS.forEach(field => {
            const paths = toPathList(this.form.core_fields[field.key]);
            coreFields[field.key] = paths.length ? paths : '';
          });
        }

        const attributes = {};
        this.attributes.forEach(row => {
          const key = (row.key || '').trim();
          if (key && row.field) {
            attributes[key] = row.field;
          }
        });
        coreFields.attributes = attributes;
        metadataOptions.core_fields = coreFields;

        const formData = new FormData();
        formData.append('title', schema.title);
        formData.append('agency', schema.agency || '');
        formData.append('description', typeof schema.description === 'string' ? schema.description : '');
        formData.append('metadata_options', JSON.stringify(metadataOptions));

        this.saving = true;
        axios.post(this.baseApiUrl + '/update/' + encodeURIComponent(this.schemaUid), formData)
          .then(() => {
            EventBus.$emit('onSuccess', this.$t('schema_mappings_updated'));
            this.$router.push(this.backRoute);
          })
          .catch(error => {
            this.formErrorMessage = (error.response && error.response.data && error.response.data.message)
              ? error.response.data.message
              : this.$t('schema_mappings_update_failed');
          })
          .finally(() => {
            this.saving = false;
          });
      }
    }
  };

  const routes = [
    { path: '/', name: 'schemas-list', component: SchemaList },
    { path: '/create', name: 'create-schema', component: SchemaForm, props: { mode: 'create' } },
    { path: '/edit/:uid', name: 'edit-schema', component: SchemaForm, props: route => ({ mode: 'edit', schemaUid: route.params.uid }) },
    { path: '/mappings/:uid', name: 'schema-mappings', component: SchemaMappings, props: route => ({ schemaUid: route.params.uid }) },
    { path: '/schema/:uid', name: 'schema-detail', component: SchemaDetail, props: route => ({ schemaUid: route.params.uid }) }
  ];

  const router = new VueRouter({
    mode: 'hash',
    routes
  });

  new Vue({
    el: '#app',
    i18n,
    vuetify,
    router,
    data() {
      return {
        baseApiRoot
      };
    },
    methods: {
      pageLink(page) {
        const site = (typeof CI !== 'undefined' && CI.site_url)
          ? CI.site_url.replace(/\/+$/, '')
          : '';
        if (!site) {
          return;
        }
        window.location.href = site + '/' + page;
      }
    }
  });
})();
