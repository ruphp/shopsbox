const path=require('node:path'),fs=require('node:fs');
const sharp=require('C:/Users/perms/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/sharp');
const root=path.resolve(__dirname,'../..'),theme=process.argv.includes('--gifts')?'gifts':'flowers',folder=theme==='gifts'?'gift-styles':'flower-styles',styles=require('../../resources/storefront-kits/'+theme+'/styles.json').styles;
(async()=>{const out=path.join(root,'public/assets/system-media/kit-previews',theme);fs.mkdirSync(out,{recursive:true});for(const id of Object.keys(styles)){await sharp(path.join(root,'var',folder,id+'-1440-full.png')).resize({width:460}).webp({quality:78}).toFile(path.join(out,id+'.webp'));console.log(id);}})().catch(error=>{console.error(error);process.exitCode=1;});
