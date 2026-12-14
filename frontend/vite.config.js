import react from '@vitejs/plugin-react'
import { defineConfig } from 'vite'
import tailwindcss from '@tailwindcss/vite' // <-- added @ here!

// https://vite.dev/config/
export default defineConfig({
  devtools: {
    
    apply: 'serve',
  },
  plugins: [react(), tailwindcss()],
})