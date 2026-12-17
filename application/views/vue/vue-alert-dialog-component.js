// Global alert dialog component
Vue.component('alert-dialog', {
  template: `
    <v-dialog v-model="visible" max-width="440" persistent content-class="fm-confirm">
      <v-card class="page-card">
        <div class="fm-confirm-body">
          <div class="fm-confirm-title">
            <v-icon :style="{ color: iconColor }">{{ icon }}</v-icon>
            {{ title }}
          </div>
          <div class="fm-confirm-message alert-dialog-message">{{ message }}</div>
        </div>
        <div class="fm-confirm-actions">
          <v-btn class="page-btn page-btn-primary" color="primary" depressed small @click="close">OK</v-btn>
        </div>
      </v-card>
    </v-dialog>
  `,
  data() {
    return {
      visible: false,
      message: '',
      color: 'info',
      customTitle: '',
      resolve: null,
    };
  },
  computed: {
    title() {
      // Use custom title if provided, otherwise use default based on color
      if (this.customTitle) {
        return this.customTitle;
      }
      const titles = {
        'error': 'Error',
        'success': 'Success',
        'warning': 'Warning',
        'info': 'Information',
      };
      return titles[this.color] || 'Alert';
    },
    icon() {
      const icons = {
        'error': 'mdi-alert-circle',
        'success': 'mdi-check-circle',
        'warning': 'mdi-alert',
        'info': 'mdi-information',
      };
      return icons[this.color] || 'mdi-information';
    },
    iconColor() {
      const colors = {
        'error': '#c62828',
        'success': '#1d6b47',
        'warning': '#b26a00',
        'info': '#526bc7',
      };
      return colors[this.color] || '#526bc7';
    }
  },
  methods: {
    show({ message, color = 'info', title = '', resolve }) {
      this.message = message;
      this.color = color;
      this.customTitle = title;
      this.resolve = resolve;
      this.visible = true;
    },
    close() {
      this.visible = false;
      if (this.resolve) {
        this.resolve();
      }
      this.message = '';
      this.customTitle = '';
      this.resolve = null;
    }
  },
  mounted() {
    EventBus.$on('alert', this.show);
  },
});

