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

    /** Most separate periods or series named in a note's "where" before it is summarized. */
    NOTE_WHERE_MAX_ITEMS: 4,

    /** Position of a period on its own calendar (years, half-years, quarters, months), or null for other formats. */
    periodOrdinal: function (t) {
        var s = String(t).trim().toUpperCase();
        var m;
        if ((m = /^(\d{4})$/.exec(s))) { return { freq: 'A', n: Number(m[1]) }; }
        if ((m = /^(\d{4})-?S([12])$/.exec(s))) { return { freq: 'S', n: Number(m[1]) * 2 + Number(m[2]) }; }
        if ((m = /^(\d{4})-?Q([1-4])$/.exec(s))) { return { freq: 'Q', n: Number(m[1]) * 4 + Number(m[2]) }; }
        if ((m = /^(\d{4})-?M?(\d{2})$/.exec(s))) { return { freq: 'M', n: Number(m[1]) * 12 + Number(m[2]) }; }
        return null;
    },

    /**
     * Whether period b directly follows period a: by the calendar when both are years, half-years, quarters or
     * months of the same frequency (1990 and 1995 never join, even when nothing lies between them on the axis),
     * else by their positions on the axis.
     */
    periodsAdjacent: function (a, b, posA, posB) {
        var pa = IndicatorNotesUtil.periodOrdinal(a);
        var pb = IndicatorNotesUtil.periodOrdinal(b);
        if (pa && pb && pa.freq === pb.freq) {
            return pb.n === pa.n + 1;
        }
        return posA >= 0 && posB === posA + 1;
    },

    /**
     * Where a numbered chart note is marked in a view, from its plotted points: e.g. "2018–2020",
     * "Australia: 2019; Victoria: 2015–2016" or, on a single-period bar chart, "Australia, Victoria".
     * Leaves out what the view fixes: series names when one series is plotted, the period on a single-period chart.
     * Same as NADA's describeNotePoints (frontend/shared/timeseries/indicatorNotes.js).
     *
     * @param {{ singlePeriod: boolean, labels: string[], datasets: Array }} model labels are periods, or bar
     *   categories when singlePeriod; data items are numbers or { x, y, t } points (t = period)
     * @param {Array<{ dsIndex: number, index: number }>} points plotted points the note is marked on
     * @returns {string}
     */
    describeNotePoints: function (model, points) {
        if (!points || !points.length) {
            return '';
        }
        var max = IndicatorNotesUtil.NOTE_WHERE_MAX_ITEMS;
        var datasets = model.datasets || [];
        var labels = model.labels || [];
        var many = function (count, noun, items) {
            return count <= max ? items.join(', ') : count + ' ' + noun;
        };
        var dsLabel = function (i) {
            return datasets[i] && datasets[i].label != null ? String(datasets[i].label) : '';
        };

        if (model.singlePeriod) {
            var names = [];
            points.forEach(function (p) {
                var cat = labels[p.index] != null ? String(labels[p.index]) : '';
                var grp = datasets.length > 1 ? dsLabel(p.dsIndex) : '';
                var name = [cat, grp].filter(Boolean).join(' · ');
                if (name && names.indexOf(name) === -1) {
                    names.push(name);
                }
            });
            return many(names.length, 'values', names);
        }

        var periodOf = function (p) {
            var point = datasets[p.dsIndex] && datasets[p.dsIndex].data ? datasets[p.dsIndex].data[p.index] : null;
            if (point && typeof point === 'object' && point.t != null) {
                return String(point.t);
            }
            return labels[p.index] != null ? String(labels[p.index]) : '';
        };
        var seriesOrder = [];
        var bySeries = {};
        points.forEach(function (p) {
            var t = periodOf(p);
            if (!bySeries[p.dsIndex]) {
                bySeries[p.dsIndex] = {};
                seriesOrder.push(p.dsIndex);
            }
            bySeries[p.dsIndex][labels.indexOf(t)] = t;
        });
        var periodText = function (byPos) {
            var sorted = Object.keys(byPos).map(Number).sort(function (a, b) { return a - b; })
                .map(function (pos) { return [pos, byPos[pos]]; });
            var ranges = [];
            sorted.forEach(function (entry) {
                var last = ranges[ranges.length - 1];
                if (last && IndicatorNotesUtil.periodsAdjacent(last.end, entry[1], last.endPos, entry[0])) {
                    last.end = entry[1];
                    last.endPos = entry[0];
                } else {
                    ranges.push({ start: entry[1], end: entry[1], endPos: entry[0] });
                }
            });
            if (ranges.length > max) {
                return sorted.length + ' periods between ' + sorted[0][1] + ' and ' + sorted[sorted.length - 1][1];
            }
            return ranges.map(function (r) { return r.start === r.end ? r.start : r.start + '–' + r.end; }).join(', ');
        };

        if (datasets.length <= 1) {
            return periodText(bySeries[seriesOrder[0]]);
        }
        var parts = seriesOrder.map(function (i) {
            return { series: dsLabel(i), periods: periodText(bySeries[i]) };
        });
        var same = parts.every(function (x) { return x.periods === parts[0].periods; });
        if (same) {
            return many(parts.length, 'series', parts.map(function (x) { return x.series; })) + ': ' + parts[0].periods;
        }
        if (parts.length > max) {
            return parts.length + ' series';
        }
        return parts.map(function (x) { return x.series + ': ' + x.periods; }).join('; ');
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
