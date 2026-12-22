import {defineConfig} from 'vite';
export default defineConfig({define:{'process.env.NODE_ENV':JSON.stringify('production')},build:{outDir:'../view/adminhtml/web/app',emptyOutDir:true,lib:{entry:'src/main.tsx',name:'DEL001TranslationManager',formats:['iife'],fileName:()=> 'app.js',cssFileName:'app'},target:'es2020',sourcemap:false}});
