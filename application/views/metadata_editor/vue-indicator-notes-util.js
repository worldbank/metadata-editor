// Data notes for indicator chart/table views.
//
// Chart-data records carry `notes: { FOOTNOTE_COLUMN: [note_idno], _matched: ['#<id>'] }` (_matched = notes
// matched by scope); the response carries each note once in `notes: { key: { note, type, type_label, scope } }`,
// unknown note IDs in `metadata.notes_missing`, dataset notes in `table_notes` and notes that apply to every
// row of the view in `view_notes` (listed without markers).
// Markers are numbered 1..n per view in order of first appearance; each note is listed once.

var IndicatorNotesUtil = {

    /**
     * Note categories (CL_NOTE_TYPE codes) that flag the values they are attached to in charts and tables.
     * Only notes marked on individual values are used: dataset notes and notes that cover the whole view
     * are listed without flags.
     */
    CATEGORY_FLAGS: {
        ANOMALY: { key: 'anomaly', label: 'Anomaly', color: '#e65100', background: '#fff3e0', pointStyle: 'rectRot', icon: 'mdi-rhombus' }
    },

    /**
     * Flag for a value from its note ids, or null.
     * @param {string[]} ids  note ids of the value (record notes)
     * @param {Object} dictionary  id => { type, ... } from the chart-data response
     */
    categoryFlag: function (ids, dictionary) {
        if (!ids || !ids.length || !dictionary) {
            return null;
        }
        for (var i = 0; i < ids.length; i++) {
            var entry = dictionary[ids[i]];
            var code = entry && entry.type ? String(entry.type).toUpperCase() : '';
            if (code && IndicatorNotesUtil.CATEGORY_FLAGS[code]) {
                return IndicatorNotesUtil.CATEGORY_FLAGS[code];
            }
        }
        return null;
    },

    /** Split a footnote cell ("N03; N04") into unique trimmed ids. */
    splitIds: function (value) {
        var out = [];
        if (value === null || value === undefined) {
            return out;
        }
        String(value).split(';').forEach(function (part) {
            var id = part.trim();
            if (id !== '' && out.indexOf(id) === -1) {
                out.push(id);
            }
        });
        return out;
    },

    /** Note ids of one record, unique, in footnote-column order then id order. */
    cellNoteIds: function (record) {
        var out = [];
        if (!record || !record.notes || typeof record.notes !== 'object') {
            return out;
        }
        Object.keys(record.notes).forEach(function (col) {
            var ids = record.notes[col];
            if (!Array.isArray(ids)) {
                return;
            }
            ids.forEach(function (id) {
                id = String(id).trim();
                if (id !== '' && out.indexOf(id) === -1) {
                    out.push(id);
                }
            });
        });
        return out;
    },

    /**
     * Numbering for one view.
     * @param {Object} dictionary  id => { note, column? } from the chart-data response
     * @returns {{ markers: function(string[]): number[], list: function(): Array }}
     */
    createNumbering: function (dictionary) {
        dictionary = dictionary && typeof dictionary === 'object' ? dictionary : {};
        var numberById = {};
        var order = [];
        return {
            /** Marker numbers for a cell's note ids (assigns new numbers on first use), ascending. */
            markers: function (ids) {
                var nums = [];
                (ids || []).forEach(function (id) {
                    if (!numberById[id]) {
                        order.push(id);
                        numberById[id] = order.length;
                    }
                    if (nums.indexOf(numberById[id]) === -1) {
                        nums.push(numberById[id]);
                    }
                });
                return nums.sort(function (a, b) { return a - b; });
            },
            /** Notes used in this view: [{ number, id, text, column, missing, typeLabel, flag }] in marker order. */
            list: function () {
                return order.map(function (id, i) {
                    var entry = dictionary[id];
                    var missing = !entry || entry.note === undefined || entry.note === null || String(entry.note).trim() === '';
                    return {
                        number: i + 1,
                        id: id,
                        text: missing ? '' : String(entry.note),
                        column: entry && entry.column ? String(entry.column) : '',
                        missing: missing,
                        typeLabel: IndicatorNotesUtil.typeLabel(entry),
                        flag: IndicatorNotesUtil.categoryFlag([id], dictionary)
                    };
                });
            }
        };
    },

    /** Type label to show next to a note, or '' for general notes and notes without a type. */
    typeLabel: function (entry) {
        if (!entry || !entry.type || entry.type === 'GENERAL') {
            return '';
        }
        return entry.type_label ? String(entry.type_label) : String(entry.type);
    },

    /** "1,3" for superscripts. */
    formatMarkers: function (numbers) {
        return (numbers || []).join(',');
    },

    /**
     * "n. text" lines for marker numbers, using a view's notes list (from numbering.list()).
     * @param {number[]} numbers
     * @param {Array} notesList
     * @param {string} missingText shown for ids without text
     * @param {number} [maxLength] truncate each text (0 = no limit)
     */
    noteLines: function (numbers, notesList, missingText, maxLength) {
        var byNumber = {};
        (notesList || []).forEach(function (n) {
            byNumber[n.number] = n;
        });
        return (numbers || []).map(function (num) {
            var note = byNumber[num];
            var text = note ? (note.missing ? missingText : note.text) : '';
            if (maxLength && text.length > maxLength) {
                text = text.slice(0, maxLength - 3) + '...';
            }
            return num + '. ' + text;
        });
    }
};
