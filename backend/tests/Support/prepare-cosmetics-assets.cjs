const fs=require('node:fs'),path=require('node:path');
const sharp=require('C:/Users/perms/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/sharp');
const manifest=require('../../resources/storefront-kits/cosmetics/banner-provenance.json');
const root=path.resolve(__dirname,'../..'),out=path.join(root,'public/assets/demo/cosmetics');
fs.mkdirSync(out,{recursive:true});
(async()=>{let bytes=0;for(const asset of manifest.assets){if(asset.branded!==false)throw new Error('Demo source must be unbranded: '+asset.name);const target=path.join(out,asset.name+'.webp');await sharp(path.join(manifest.source_directory,asset.source)).resize(asset.kind==='banner'?1920:900,asset.kind==='banner'?768:900,{fit:'cover',position:'centre'}).webp({quality:86}).toFile(target);const size=fs.statSync(target).size;bytes+=size;console.log(asset.name,size);}console.log('TOTAL',manifest.assets.length,bytes);})().catch(error=>{console.error(error);process.exitCode=1;});
