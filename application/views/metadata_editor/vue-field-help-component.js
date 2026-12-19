// Help on the form ///////////////////////////////////////////////////////////
// Help on: the full help text shows under every field label.
// Help off: help is hidden; the (?) next to a label shows that field's help.
// The choice is kept in localStorage.
window.FieldHelpState = Vue.observable({
    on: (function () {
        try { return localStorage.getItem('me-field-help') !== 'off'; } catch (e) { return true; }
    })(),
    open: {}
});

// switch in the section title bar
Vue.component('field-help-toggle', {
    computed: {
        on() { return FieldHelpState.on; }
    },
    methods: {
        toggle() {
            FieldHelpState.on = !FieldHelpState.on;
            FieldHelpState.open = {};
            try { localStorage.setItem('me-field-help', FieldHelpState.on ? 'on' : 'off'); } catch (e) {}
        }
    },
    template: `
        <button type="button" class="field-help-toggle" role="switch"
            :aria-checked="on ? 'true' : 'false'"
            :title="on ? 'Hide help under every field' : 'Show help under every field'"
            @click="toggle">
            <i class="far fa-question-circle"></i>
            <span>{{ $t('help') || 'Help' }}</span>
            <span class="sw" aria-hidden="true"></span>
        </button>`
});

// (?) next to the label, only while help is off
Vue.component('field-help-btn', {
    props: ['fieldKey', 'text'],
    computed: {
        visible() { return !!this.text && !FieldHelpState.on; },
        pressed() { return !!FieldHelpState.open[this.fieldKey]; }
    },
    methods: {
        toggle() { Vue.set(FieldHelpState.open, this.fieldKey, !this.pressed); }
    },
    template: `
        <button v-if="visible" type="button" class="field-help-btn"
            :aria-pressed="pressed ? 'true' : 'false'"
            :aria-label="$t('help') || 'Help'"
            @click.prevent.stop="toggle">
            <i class="far fa-question-circle"></i>
        </button>`
});

// help text, between the label and the input
Vue.component('field-help', {
    props: ['fieldKey', 'text'],
    computed: {
        trimmed() { return typeof this.text === 'string' ? this.text.trim() : ''; },
        shown() { return !!this.trimmed && (FieldHelpState.on || !!FieldHelpState.open[this.fieldKey]); }
    },
    template: `<div v-if="shown" class="field-help">{{trimmed}}</div>`
});
