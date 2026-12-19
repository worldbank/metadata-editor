/// Shared by the project validation card (overview) and the validation report page
//
// Validation runs in layers, each with its own status:
//   checking | ok | issues | info | skipped | empty | error
//
// A component using the mixin has:
//   - data:    layers { id: ValidationLayersUtil.newLayer() }
//   - methods: layerChecks() returning { id: function } where each function
//              resolves to the parts of a layer it sets, and runValidation()
var ValidationLayersUtil = {
    newLayer: function() {
        return { status: 'checking', issues: [], message: '', limited: false, data: null };
    },

    // template fields with the groups they are in (columns of a table are not included)
    templateFields: function(template) {
        const list = [];
        const walk = function(items, parents) {
            (items || []).forEach(function(item) {
                const is_group = Array.isArray(item.items);
                list.push({ item: item, parents: parents, is_group: is_group });
                if (is_group) {
                    walk(item.items, parents.concat(item));
                }
            });
        };
        walk(template && template.items, []);
        return list;
    },

    /**
     * Find the form page for a metadata path
     * @param {object} template Template with items
     * @param {string} path a.b[0].c, a.b.0.c or /a/b/0/c
     * @returns {object} { route, label, title }, all empty if the template has no such field
     */
    locateField: function(template, path) {
        path = String(path || '').replace(/^\//, '').replace(/\//g, '.');
        const fields = this.templateFields(template);
        const titles = list => list.map(item => item.title).filter((t, i, all) => t && t !== all[i - 1]).join(' › ');

        // position of the first row number, written as a[0].b or a.0.b
        const row = path.match(/\[(\d+)\]|\.(\d+)(?=\.|$)/);
        const base = row ? path.substring(0, row.index) : path;
        const row_label = row ? ' · row ' + (Number(row[1] || row[2]) + 1) : '';

        const exact = fields.find(f => f.item.key === base);
        if (exact && !exact.is_group) {
            return {
                route: '/study/' + base,
                label: (row ? titles(exact.parents.concat(exact.item)) : titles(exact.parents)) + row_label,
                title: exact.item.title || ''
            };
        }

        // a group has no form of its own: open its first required field
        const inside = fields.filter(f => !f.is_group
            && (exact ? f.parents.includes(exact.item) : String(f.item.key).indexOf(base + '.') === 0));
        if (base && inside.length) {
            const first = inside.find(f => f.item.is_required) || inside[0];
            return {
                route: '/study/' + first.item.key,
                label: exact ? titles(exact.parents) : '',
                title: exact ? (exact.item.title || '') : ''
            };
        }

        // a value inside a field, such as a column of a table
        const parts = base.split('.');
        while (parts.length > 1) {
            parts.pop();
            const parent = fields.find(f => !f.is_group && f.item.key === parts.join('.'));
            if (parent) {
                return { route: '/study/' + parent.item.key, label: titles(parent.parents.concat(parent.item)), title: '' };
            }
        }
        return { route: '', label: '', title: '' };
    },

    mixin: {
        computed: {
            projectIsDirty() {
                return !!this.$root.is_dirty;
            },
            savedVersionLabel() {
                return 'Last saved version' + (this.projectIsDirty ? ', without your unsaved changes' : '');
            }
        },
        watch: {
            // saved or discarded: the saved version may have changed
            projectIsDirty: function(dirty) {
                if (!dirty) {
                    this.runValidation();
                }
            }
        },
        beforeDestroy: function() {
            // drop results of checks still running
            this._runs = null;
        },
        methods: {
            // run one layer; only the latest run of a layer may set its result
            runLayer: async function(id) {
                if (this._isDestroyed) return;
                this._runs = this._runs || {};
                const run = this._runs[id] = (this._runs[id] || 0) + 1;
                this.layers[id].status = 'checking';

                let result;
                try {
                    result = await this.layerChecks()[id]();
                } catch (error) {
                    console.log(id + ' validation failed', error);
                    const data = error.response && error.response.data;
                    result = { status: 'error', message: (data && data.message) || error.message || '' };
                }
                if (!this._runs || this._runs[id] !== run) return;
                this.layers[id] = Object.assign(ValidationLayersUtil.newLayer(), result);
            },
            loadServerValidation: async function(path) {
                const response = await axios.get(CI.base_url + '/api/validation/' + this.$store.state.project_id + '/' + path);
                const data = response.data;
                const result = data && (data.validation || data.result);
                if (!result || data.status !== 'success') {
                    throw new Error((data && data.message) || 'Unexpected response');
                }
                return result;
            },
            serverResult: function(validation, issues) {
                if (validation.valid && !issues.length) {
                    return { status: 'ok', data: validation };
                }
                return {
                    status: 'issues',
                    issues: issues,
                    message: issues.length ? '' : 'The check failed without giving details.',
                    limited: !!validation.limit_reached,
                    data: validation
                };
            },
            checkSchema: async function() {
                const validation = await this.loadServerValidation('schema');
                const issues = (validation.issues || []).map(issue => {
                    const path = String(issue.path || issue.property || '').replace(/^\//, '').replace(/\//g, '.');
                    const place = this.locateField(path);
                    return {
                        type: issue.type || '',
                        messages: [issue.message || ''],
                        detail: place.label || path,
                        path: path,
                        route: place.route,
                        expected: issue.expected_type && issue.actual_type
                            ? 'Expected ' + issue.expected_type + ', found ' + issue.actual_type
                            : ''
                    };
                });
                return this.serverResult(validation, issues);
            },
            locateField: function(path) {
                const template = this.$store.state.formTemplate;
                return ValidationLayersUtil.locateField(template && template.template, path);
            },
            variableMessage: function(issue) {
                return issue.property === 'labl' ? 'Label is missing' : (issue.message || '');
            },
            dataFileName: function(fid) {
                const file = (this.$store.state.data_files || []).find(f => f.file_id === fid);
                return (file && file.file_name) || '';
            },
            openIssue: function(issue) {
                if (!issue.route) return;
                store.commit('tree_active_node_path', issue.route.replace(/^\/(study\/)?/, ''));
                this.$router.push(issue.route);
            },
            statusLabel: function(layer) {
                const labels = {
                    checking: 'Checking…',
                    ok: 'No issues',
                    error: 'Couldn\'t check',
                    skipped: 'Not checked'
                };
                if (layer.label) return layer.label;
                if (labels[layer.status]) return labels[layer.status];
                const n = layer.issues.length;
                if (!n) return 'Failed';
                return n + (layer.limited ? '+' : '') + (n === 1 && !layer.limited ? ' issue' : ' issues');
            },
            statusIcon: function(layer) {
                return {
                    ok: 'mdi-check-circle-outline',
                    issues: 'mdi-alert-circle-outline',
                    error: 'mdi-help-circle-outline',
                    skipped: 'mdi-help-circle-outline'
                }[layer.status];
            }
        }
    }
};
