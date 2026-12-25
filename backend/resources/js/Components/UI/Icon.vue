<template>
    <svg :width="size" :height="size" viewBox="0 0 24 24" fill="none"
         stroke="currentColor" :stroke-width="strokeWidth"
         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"
         class="ui-icon">
        <path v-for="(d, i) in paths" :key="'p' + i" :d="d" />
        <circle v-for="(c, i) in circles" :key="'c' + i" :cx="c[0]" :cy="c[1]" :r="c[2]" />
        <line v-for="(l, i) in lines" :key="'l' + i" :x1="l[0]" :y1="l[1]" :x2="l[2]" :y2="l[3]" />
    </svg>
</template>

<script>
// Lucide-style stroke icons (ISC licensed path data, lucide.dev).
// Usage: <Icon name="package" :size="18" /> — inherits color via currentColor.
const LIB = {
    'layout-dashboard': {
        paths: ['M3 3h7v9H3z', 'M14 3h7v5h-7z', 'M14 12h7v9h-7z', 'M3 16h7v5H3z'],
    },
    'package': {
        paths: [
            'M16.5 9.4 7.55 4.24',
            'M21 8v8a2 2 0 0 1-1 1.73l-7 4a2 2 0 0 1-2 0l-7-4A2 2 0 0 1 3 16V8a2 2 0 0 1 1-1.73l7-4a2 2 0 0 1 2 0l7 4A2 2 0 0 1 21 8z',
            'M3.3 7 12 12l8.7-5',
            'M12 22V12',
        ],
    },
    'arrow-down-to-line': {
        paths: ['M12 17V3', 'm6 11 6 6 6-6', 'M19 21H5'],
    },
    'arrow-up-from-line': {
        paths: ['M18 21h-12', 'M12 3v18', 'm6 9 6-6 6 6'],
    },
    'bar-chart-3': {
        paths: ['M3 3v16a2 2 0 0 0 2 2h16', 'M18 17V9', 'M13 17V5', 'M8 17v-3'],
    },
    'settings': {
        paths: [
            'M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z',
        ],
        circles: [[12, 12, 3]],
    },
    'users': {
        paths: ['M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2', 'M22 21v-2a4 4 0 0 0-3-3.87', 'M13 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0z', 'M16 3.13a4 4 0 0 1 0 7.75'],
    },
    'user': {
        paths: ['M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2', 'M16 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0z'],
    },
    'bell': {
        paths: ['M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9', 'M10.3 21a1.94 1.94 0 0 0 3.4 0'],
    },
    'log-out': {
        paths: ['M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4', 'm16 17 5-5-5-5', 'M21 12H9'],
    },
    'sun': {
        paths: ['M12 2v2', 'M12 20v2', 'm4.93 4.93 1.41 1.41', 'm17.66 17.66 1.41 1.41', 'M2 12h2', 'M20 12h2', 'm6.34 17.66-1.41 1.41', 'm19.07 4.93-1.41 1.41'],
        circles: [[12, 12, 4]],
    },
    'moon': {
        paths: ['M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z'],
    },
    'plus': {
        paths: ['M5 12h14', 'M12 5v14'],
    },
    'search': {
        circles: [[11, 11, 8]],
        paths: ['m21 21-4.35-4.35'],
    },
    'pencil': {
        paths: ['M21.174 6.812a1 1 0 0 0-3.986-3.987L3.842 16.174a2 2 0 0 0-.5.83l-1.321 4.352a.5.5 0 0 0 .623.622l4.353-1.32a2 2 0 0 0 .83-.497z', 'm15 5 4 4'],
    },
    'eye': {
        paths: ['M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0'],
        circles: [[12, 12, 3]],
    },
    'trash-2': {
        paths: ['M3 6h18', 'M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6', 'M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2', 'M10 11v6', 'M14 11v6'],
    },
    'x': {
        paths: ['M18 6 6 18', 'm6 6 12 12'],
    },
    'calendar': {
        paths: ['M8 2v4', 'M16 2v4', 'M21 13V6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-5', 'M3 10h18'],
    },
    'alert-triangle': {
        paths: ['m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3'],
        lines: [[12, 9, 12, 13]],
        circles: [[12, 17, 0.01]],
    },
    'check': {
        paths: ['M20 6 9 17l-5-5'],
    },
    'check-circle-2': {
        paths: ['M22 11.08V12a10 10 0 1 1-5.93-9.14'],
        lines: [[22, 4, 12, 14.01]],
    },
    'clock': {
        circles: [[12, 12, 10]],
        paths: ['M12 6v6l4 2'],
    },
    'wallet': {
        paths: ['M19 7V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2', 'M21 12a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v0a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v0z'],
    },
    'award': {
        paths: [
            'm15.477 12.89 1.515 8.526a.5.5 0 0 1-.81.47l-3.58-2.687a1 1 0 0 0-1.197 0l-3.586 2.686a.5.5 0 0 1-.81-.469l1.514-8.526',
        ],
        circles: [[12, 8, 6]],
    },
    'refresh-cw': {
        paths: ['M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8', 'M21 3v5h-5', 'M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16', 'M8 16H3v5'],
    },
    'camera': {
        paths: ['M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3l-2.5-3z'],
        circles: [[12, 13, 3]],
    },
    'inbox': {
        paths: ['M22 12h-6l-2 3h-4l-2-3H2', 'M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z'],
    },
    'clipboard-list': {
        paths: ['M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2', 'M9 2h6a1 1 0 0 1 1 1v2a1 1 0 0 1-1 1H9a1 1 0 0 1-1-1V3a1 1 0 0 1 1-1z', 'M12 11h4', 'M12 16h4', 'M8 11h.01', 'M8 16h.01'],
    },
    'zap': {
        paths: ['M4 14a1 1 0 0 1-.78-1.63l9.9-10.2a.5.5 0 0 1 .86.46l-1.92 6.02A1 1 0 0 0 13 10h7a1 1 0 0 1 .78 1.63l-9.9 10.2a.5.5 0 0 1-.86-.46l1.92-6.02A1 1 0 0 0 11 14z'],
    },
    'trophy': {
        paths: ['M6 9H4.5a2.5 2.5 0 0 1 0-5H6', 'M18 9h1.5a2.5 2.5 0 0 0 0-5H18', 'M4 22h16', 'M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20.24 7 22', 'M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20.24 17 22', 'M18 2H6v7a6 6 0 0 0 12 0V2Z'],
    },
    'download': {
        paths: ['M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4', 'm7 10 5 5 5-5', 'M12 15V3'],
    },
    'upload': {
        paths: ['M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4', 'm17 8-5-5-5 5', 'M12 3v12'],
    },
    'lock': {
        paths: ['M5 11h14v10a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2z', 'M8 11V7a4 4 0 0 1 8 0v4'],
    },
    'mail': {
        paths: ['M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z', 'm22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7'],
    },
    'info': {
        circles: [[12, 12, 10]],
        paths: ['M12 16v-4', 'M12 8h.01'],
    },
    'scan': {
        paths: ['M3 7V5a2 2 0 0 1 2-2h2', 'M17 3h2a2 2 0 0 1 2 2v2', 'M21 17v2a2 2 0 0 1-2 2h-2', 'M7 21H5a2 2 0 0 1-2-2v-2'],
    },
    'eye-off': {
        paths: ['M9.88 9.88a3 3 0 1 0 4.24 4.24', 'M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68', 'M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61', 'm2 2 20 20'],
    },
    'shield-check': {
        paths: ['M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10', 'm9 12 2 2 4-4'],
    },
    'home': {
        paths: ['m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z', 'M9 22V12h6v10'],
    },
    'store': {
        paths: ['M2 7a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v2a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2Z', 'M4 11v9a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-9', 'M9 22V12h6v10'],
    },
    'barcode': {
        paths: ['M3 5v14', 'M8 5v14', 'M12 5v14', 'M17 5v14', 'M21 5v14'],
    },
    'arrow-left': {
        paths: ['m12 19-7-7 7-7', 'M19 12H5'],
    },
    'history': {
        paths: ['M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8', 'M3 3v5h5'],
        circles: [[12, 12, 0.01]],
        lines: [[12, 7, 12, 12], [12, 12, 15, 14]],
    },
    'pause-circle': {
        circles: [[12, 12, 10]],
        lines: [[10, 15, 10, 9], [14, 15, 14, 9]],
    },
    'play-circle': {
        circles: [[12, 12, 10]],
        paths: ['m10 8 6 4-6 4V8z'],
    },
    'maximize': {
        paths: ['M8 3H5a2 2 0 0 0-2 2v3', 'M21 8V5a2 2 0 0 0-2-2h-3', 'M3 16v3a2 2 0 0 0 2 2h3', 'M16 21h3a2 2 0 0 0 2-2v-3'],
    },
    'minimize': {
        paths: ['M8 3v3a2 2 0 0 1-2 2H3', 'M21 8h-3a2 2 0 0 1-2-2V3', 'M3 16h3a2 2 0 0 1 2 2v3', 'M16 21v-3a2 2 0 0 1 2-2h3'],
    },
    'minus': {
        paths: ['M5 12h14'],
    },
    'trash': {
        paths: ['M3 6h18', 'M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6', 'M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2'],
    },
    'credit-card': {
        paths: ['M2 5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5z'],
        lines: [[2, 10, 22, 10]],
    },
    'tag': {
        paths: ['M12 2H2v10l9.29 9.29c.94.94 2.48.94 3.42 0l6.58-6.58c.94-.94.94-2.48 0-3.42L12 2Z'],
        circles: [[7, 7, 1]],
    },
    'printer': {
        paths: ['M6 9V2h12v7', 'M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2', 'M6 14h12v8H6z'],
    },
    'percent': {
        paths: ['m19 5-14 14'],
        circles: [[6.5, 6.5, 2.5], [17.5, 17.5, 2.5]],
    },
    'shopping-cart': {
        circles: [[9, 21, 1], [20, 21, 1]],
        paths: ['M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6'],
    },
};

export default {
    name: 'Icon',
    props: {
        name: { type: String, required: true },
        size: { type: [Number, String], default: 18 },
        strokeWidth: { type: [Number, String], default: 2 },
    },
    computed: {
        def() {
            return LIB[this.name] || {};
        },
        paths() {
            return this.def.paths || [];
        },
        circles() {
            return this.def.circles || [];
        },
        lines() {
            return this.def.lines || [];
        },
    },
};
</script>

<style scoped>
.ui-icon {
    display: inline-block;
    vertical-align: -0.15em;
    flex-shrink: 0;
}
</style>
