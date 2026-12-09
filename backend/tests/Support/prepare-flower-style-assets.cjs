const fs=require('node:fs'),path=require('node:path');
const sharp=require('C:/Users/perms/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/sharp');
const root=path.resolve(__dirname,'../..'),manifest=require('../../resources/storefront-kits/flowers/banner-provenance.json');
const source=process.argv[2];if(!source)throw Error('Generated image directory required');
(async()=>{for(const asset of manifest.assets){const target=path.join(root,'public/assets/demo/flowers',asset.name+'.webp');if(fs.existsSync(target))continue;await sharp(path.join(source,asset.source)).resize({width:1920,withoutEnlargement:true}).webp({quality:86}).toFile(target);console.log(asset.name,fs.statSync(target).size);}})().catch(e=>{console.error(e);process.exitCode=1;});
