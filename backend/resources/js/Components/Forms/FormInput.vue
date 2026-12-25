<template>
  <div class="form-group">
    <label v-if="label" class="form-label" :for="inputId">
      {{ label }}
      <span v-if="required" style="color: var(--status-error);">*</span>
    </label>
    <input
      :id="inputId"
      :type="type"
      :value="modelValue"
      :placeholder="placeholder"
      :required="required"
      :disabled="disabled"
      class="form-input"
      @input="$emit('update:modelValue', $event.target.value)"
    />
    <span v-if="error" style="color: var(--status-error); font-size: 0.875rem; margin-top: 0.25rem; display: block;">
      {{ error }}
    </span>
  </div>
</template>

<script>
export default {
  name: 'FormInput',
  props: {
    modelValue: {
      type: [String, Number],
      default: ''
    },
    label: {
      type: String,
      default: ''
    },
    type: {
      type: String,
      default: 'text'
    },
    placeholder: {
      type: String,
      default: ''
    },
    required: {
      type: Boolean,
      default: false
    },
    disabled: {
      type: Boolean,
      default: false
    },
    error: {
      type: String,
      default: ''
    }
  },
  emits: ['update:modelValue'],
  computed: {
    inputId() {
      return `input-${Math.random().toString(36).substr(2, 9)}`;
    }
  }
}
</script>

<style scoped>
/* Uses .form-group, .form-label, .form-input from public/css/styles.css */
</style>
