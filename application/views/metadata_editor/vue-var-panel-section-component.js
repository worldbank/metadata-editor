/**
 * One collapsible section of the variable panel (right column of the variables page):
 * a header with the title, a short summary shown even when closed, optional action icons,
 * and the body. Open/closed is remembered per section in this browser (localStorage), so
 * someone who works in one section keeps it open from variable to variable.
 *
 * The body stays mounted when closed (v-show), so a grid inside it keeps its state.
 */
Vue.component('var-panel-section', {
    props: {
        id: { type: String, required: true },
        title: { type: String, default: '' },
        summary: { type: String, default: '' },
        defaultOpen: { type: Boolean, default: true }
    },
    data: function () {
        return {
            open: this.readOpen()
        };
    },
    methods: {
        storageKey: function () {
            return 'me_varpanel_open_' + this.id;
        },
        readOpen: function () {
            try {
                var stored = window.localStorage.getItem('me_varpanel_open_' + this.id);
                if (stored === '1') return true;
                if (stored === '0') return false;
            } catch (e) {
                // storage blocked: use the default
            }
            return this.defaultOpen;
        },
        toggle: function () {
            this.open = !this.open;
            try {
                window.localStorage.setItem(this.storageKey(), this.open ? '1' : '0');
            } catch (e) {
                // not remembered
            }
        }
    },
    template: `
        <section class="var-panel-section" :class="{'is-open': open}">
            <div class="var-panel-section-head"
                role="button" tabindex="0" :aria-expanded="open ? 'true' : 'false'"
                @click="toggle" @keydown.enter.prevent="toggle" @keydown.space.prevent="toggle">
                <v-icon small class="var-panel-chevron" aria-hidden="true">{{open ? 'mdi-chevron-down' : 'mdi-chevron-right'}}</v-icon>
                <span class="var-panel-section-title">{{title}}</span>
                <span class="var-panel-section-summary" v-if="summary" :title="summary">{{summary}}</span>
                <span class="var-panel-section-actions" v-if="$slots.actions" @click.stop @keydown.stop><slot name="actions"></slot></span>
            </div>
            <div class="var-panel-section-body" v-show="open">
                <slot></slot>
            </div>
        </section>
    `
});
