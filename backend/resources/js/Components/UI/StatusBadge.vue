<template>
  <span :class="badgeClass">
    {{ label }}
  </span>
</template>

<script>
export default {
  name: 'StatusBadge',
  props: {
    status: {
      type: String,
      required: true,
      validator: (value) => ['high', 'medium', 'low', 'out', 'success', 'warning', 'error'].includes(value)
    },
    label: {
      type: String,
      required: true
    }
  },
  computed: {
    badgeClass() {
      const statusMap = {
        high: 'status-high',
        medium: 'status-medium', 
        low: 'status-low',
        out: 'status-out',
        success: 'status-high',
        warning: 'status-medium',
        error: 'status-low'
      };
      return `status-badge ${statusMap[this.status] || 'status-medium'}`;
    }
  }
}
</script>

<style scoped>
/* Uses .status-badge classes from public/css/styles.css */
</style>
