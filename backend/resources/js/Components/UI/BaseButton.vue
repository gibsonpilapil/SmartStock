<template>
  <button 
    :class="buttonClass"
    :disabled="disabled || loading"
    @click="$emit('click', $event)"
  >
    <span v-if="loading" class="loading-spinner" style="width: 16px; height: 16px; border-width: 2px; margin-right: 8px;"></span>
    <slot />
  </button>
</template>

<script>
export default {
  name: 'BaseButton',
  props: {
    variant: {
      type: String,
      default: 'primary', // primary, secondary, danger
      validator: (value) => ['primary', 'secondary', 'danger'].includes(value)
    },
    size: {
      type: String,
      default: 'md', // sm, md, lg
    },
    disabled: {
      type: Boolean,
      default: false
    },
    loading: {
      type: Boolean,
      default: false
    }
  },
  emits: ['click'],
  computed: {
    buttonClass() {
      const classes = {
        primary: 'btn-submit',
        secondary: 'btn-cancel',
        danger: 'btn-delete'
      };
      return classes[this.variant] || 'btn-submit';
    }
  }
}
</script>

<style scoped>
/* Uses classes from public/css/styles.css */
</style>
