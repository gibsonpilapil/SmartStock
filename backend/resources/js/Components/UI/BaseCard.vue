<template>
  <div class="card">
    <div v-if="title || $slots.header" class="card-header">
      <h3 v-if="title" class="card-title">
        <span v-if="icon">{{ icon }}</span>
        {{ title }}
      </h3>
      <slot name="header" />
    </div>
    <div class="card-body">
      <slot />
    </div>
  </div>
</template>

<script>
export default {
  name: 'BaseCard',
  props: {
    title: {
      type: String,
      default: ''
    },
    icon: {
      type: String,
      default: ''
    }
  }
}
</script>

<style scoped>
/* Uses .card, .card-header, .card-title, .card-body from public/css/styles.css */
</style>
