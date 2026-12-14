import { createApp } from 'vue'

import App from './App.vue'
import './assets/app.css'
import { applyBrand } from './brand'
import router from './router'
import { loadSchool } from './school'
// Stamps light/dark on <html> as it loads, before anything paints.
import './theme'

// The caterer's logo and page backgrounds, bundled with this build.
applyBrand()
// School name, logo and theme colour (cached per device, refreshed in the background);
// a registration photo uploaded in Settings replaces the bundled one.
loadSchool()

createApp(App).use(router).mount('#app')
