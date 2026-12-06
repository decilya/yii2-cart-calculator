export default defineNuxtConfig({
    compatibilityDate: '2025-12-01',
    css: ['~/assets/css/main.css'],
    ssr: true,
    typescript: { strict: true },
    routeRules: {
        '/api/**': { proxy: 'http://localhost:8080/api/**' }
    }
})
