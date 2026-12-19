/**
 * Issue Status Badge Component
 * 
 * Displays a colored badge for issue status
 * 
 * Props:
 *   - status: String - Issue status (open, accepted, rejected, fixed, dismissed, false_positive)
 *   - small: Boolean - Small size badge (default: false)
 */
Vue.component('issue-status-badge', {
    props: {
        status: {
            type: String,
            default: 'open',
            validator: function(value) {
                return ['open', 'accepted', 'rejected', 'fixed', 'dismissed', 'false_positive'].includes(value);
            }
        },
        small: {
            type: Boolean,
            default: false
        }
    },
    computed: {
        badgeClass() {
            const classes = {
                'open': 'is-info',
                'accepted': 'is-default',
                'rejected': 'is-error',
                'fixed': 'is-default',
                'dismissed': '',
                'false_positive': 'is-draft'
            };
            return classes[this.status] || '';
        },
        badgeText() {
            const key = 'status_' + this.status;
            return this.$te(key) ? this.$t(key) : this.status;
        },
        badgeIcon() {
            const icons = {
                'open': 'mdi-alert-circle-outline',
                'accepted': 'mdi-check-circle',
                'rejected': 'mdi-close-circle',
                'fixed': 'mdi-check-all',
                'dismissed': 'mdi-minus-circle',
                'false_positive': 'mdi-alert'
            };
            return icons[this.status];
        }
    },
    template: `
        <span class="templates-badge text-capitalize" :class="badgeClass">
            <v-icon v-if="badgeIcon" x-small>{{ badgeIcon }}</v-icon>
            {{ badgeText }}
        </span>
    `
});
