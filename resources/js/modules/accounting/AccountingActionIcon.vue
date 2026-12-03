<script setup lang="ts">
import {computed} from 'vue';
const props=defineProps<{name:string}>();
const paths:Record<string,string[]>={
 view:['M2.1 12a1 1 0 0 1 0-.7C3.7 7.5 7.5 5 12 5s8.3 2.5 9.9 6.3a1 1 0 0 1 0 .7C20.3 16.5 16.5 19 12 19s-8.3-2.5-9.9-6.3Z','M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z'],
 print:['M6 8V3h12v5','M6 17H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2','M6 14h12v7H6Z','M18 11h.01'],
 'bulk-print':['M8 3h11v4','M5 6h11v4','M5 18H3V10h17v8h-3','M6 14h11v7H6Z','M16 11h.01'],
 edit:['m16 3 5 5','M4 20l5-1L21 7a2.1 2.1 0 0 0-4-4L5 15Z','M4 20h7'],
 flag:['M5 21V4','M5 4c5-4 9 4 14 0v10c-5 4-9-4-14 0'],
 logs:['M3 11a9 9 0 1 1 2.6 7.4','M3 4v7h7','M12 7v5l3 2'],
 remove:['M3 6h18','M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2','M5 6l1 14a1 1 0 0 0 1 1h10a1 1 0 0 0 1-1l1-14','M10 10v7','M14 10v7']
};
const strokes=computed(()=>paths[props.name]||paths.view);
</script><template><svg :class="'ac-action-glyph ac-action-glyph-'+name" viewBox="0 0 24 24" aria-hidden="true" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path v-for="(d,i) in strokes" :key="i" :d="d"/></svg></template>
