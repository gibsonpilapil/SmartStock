<template>
    <div :class="['skeleton-loader', customClass]" :style="styleObject"></div>
</template>

<script>
export default {
    name: 'SkeletonLoader',
    props: {
        width: {
            type: String,
            default: '100%'
        },
        height: {
            type: String,
            default: '20px'
        },
        radius: {
            type: String,
            default: '6px'
        },
        customClass: {
            type: String,
            default: ''
        }
    },
    computed: {
        styleObject() {
            return {
                width: this.width,
                height: this.height,
                borderRadius: this.radius,
            };
        }
    }
};
</script>

<style scoped>
.skeleton-loader {
    background: linear-gradient(90deg, #f1f5f9 25%, #e2e8f0 50%, #f1f5f9 75%);
    background-size: 200% 100%;
    animation: shimmer 1.5s infinite;
    display: inline-block;
}

@keyframes shimmer {
    0% {
        background-position: -200% 0;
    }
    100% {
        background-position: 200% 0;
    }
}
</style>
