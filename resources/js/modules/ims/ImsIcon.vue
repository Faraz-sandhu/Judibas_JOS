<script setup lang="ts">
withDefaults(defineProps<{name:string}>(),{name:'Items'});
const paths:Record<string,string>={Settings:'M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8 M9 3h6l1 3 3 1 2 5-2 5-3 1-1 3H9l-1-3-3-1-2-5 2-5 3-1z',
 'Store orders':'M3 4h2l3 12h11l3-9H6 M9 21h1 M17 21h1',
 Couriers:'M3 6h12v12H3z M15 10h4l3 4v4h-7 M8 18a2 2 0 1 0 0 4 2 2 0 0 0 0-4 M18 18a2 2 0 1 0 0 4 2 2 0 0 0 0-4',
 'Accounting setup':'M4 4h16v16H4z M8 8h8 M8 12h2 M14 12h2 M8 16h2 M14 16h2',
 Overview:'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z',
 Items:'m12 3 9 5-9 5-9-5z M3 8v9l9 5 9-5V8 M12 13v9 M7 5.8l9 5',
 Categories:'M4 4h6v5H4z M14 15h6v5h-6z M4 15h6v5H4z M7 9v3h10v3 M7 12v3',
 Warehouses:'m3 9 9-6 9 6v12H3z M7 21V11h10v10 M7 15h10 M7 18h10',
 Contacts:'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2 M13 4a4 4 0 0 1 0 8 M18 15a4 4 0 0 1 4 4v2 M13 8a4 4 0 1 1-8 0 4 4 0 0 1 8 0',
 'Purchase orders':'M6 3h12v18H6z M9 7h6 M9 11h6 M9 15h3',
 'Stock balances':'M4 20h16 M6 16V9 M12 16V4 M18 16v-5',
 'Movement history':'M4 8a8 8 0 1 1-1 8 M4 3v5h5 M12 7v5l3 2',
 'Sales invoices':'M5 3h14v18l-3-2-4 2-4-2-3 2z M8 8h8 M8 12h8 M12 15v3 M10 16l2 2 2-2',
 'Purchase invoices':'M5 3h14v18l-3-2-4 2-4-2-3 2z M8 8h8 M8 12h8 M12 18v-3 M10 17l2-2 2 2',
 'Accounting link':'M10 13a5 5 0 0 0 7 0l3-3a5 5 0 0 0-7-7l-2 2 M14 11a5 5 0 0 0-7 0l-3 3a5 5 0 0 0 7 7l2-2',
 'All products':'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z',
 'General Ledger':'M3 4h7l2 2 2-2h7v16h-7l-2 2-2-2H3z M12 6v16',
};
</script>
<template><svg class="ims-svg-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path :d="paths[name]||paths.Items"/></svg></template>
