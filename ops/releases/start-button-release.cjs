const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto'),{execFileSync}=require('node:child_process');
const profiles={button:{base:'04e576e612a657694512188f14cefd1fe03274bc',prefix:'shopsbox-start-button',files:['backend/public/assets/editor-icons/check.svg','backend/public/assets/store-start.css','backend/templates/tenant/store_start.html.twig']},navigation:{base:'93df823be58a7b1098e3c5f84ca70869f4b0b55d',prefix:'shopsbox-start-navigation',files:['backend/public/assets/owner-navigation.css','backend/public/assets/owner-navigation.js','backend/templates/tenant/_owner_layout.html.twig','backend/templates/tenant/_owner_navigation.html.twig']}};
profiles.contacts={base:'2926986000bff2c406d3d6939cfb81c1a772133b',prefix:'shopsbox-template-contacts',files:['backend/resources/storefront-kits/cosmetics/kit.json','backend/resources/storefront-kits/flowers/kit.json','backend/resources/storefront-kits/gifts/kit.json','backend/src/Storefront/Application/TemplateDemoFactory.php','backend/src/Tenant/Application/Service/StoreChromeNormalizer.php','backend/src/Tenant/Application/Service/StorefrontKitBlueprint.php','backend/templates/storefront/_chrome_header.html.twig','backend/templates/tenant/_appearance_chrome_fields.html.twig']};
profiles.editorQuiet={base:'606a951155d290663cc18c4f6b4bea307cb23c78',prefix:'shopsbox-editor-quiet',files:['backend/public/assets/editor-navigation.css','backend/public/assets/owner.css','backend/templates/tenant/_appearance_product_block.html.twig','backend/templates/tenant/_owner_layout.html.twig','backend/templates/tenant/store_appearance.html.twig']};
profiles.manualSave={base:'606a951155d290663cc18c4f6b4bea307cb23c78',prefix:'shopsbox-manual-appearance',files:['backend/public/assets/appearance-history.js','backend/public/assets/appearance-live-preview.js','backend/public/assets/editor-navigation.css','backend/public/assets/editor-navigation.js','backend/public/assets/owner.css','backend/src/Tenant/Infrastructure/Persistence/Doctrine/Repository/DoctrineAppearanceRevisionRepository.php','backend/src/Tenant/Presentation/Http/Controller/StoreAppearanceController.php','backend/templates/tenant/_appearance_product_block.html.twig','backend/templates/tenant/_owner_layout.html.twig','backend/templates/tenant/store_appearance.html.twig']};
profiles.pageSave={base:'d245e0bc7cc78c851ae5e106020ffb7a75de8dc5',prefix:'shopsbox-manual-page',files:['backend/public/assets/merchant-page-editor.js','backend/templates/tenant/store_appearance.html.twig']};
profiles.panelWidth={base:'deff44425c7d464a97358c394dd5cd63f04cc104',prefix:'shopsbox-context-panel',files:['backend/public/assets/editor-navigation.css','backend/public/assets/editor-navigation.js','backend/templates/tenant/store_appearance.html.twig']};
profiles.headerNav={base:'50e13ab29a866726d6e397180f95cdfc81de9803',prefix:'shopsbox-header-navigation',files:['backend/public/assets/appearance-live-preview.js','backend/public/assets/editor-navigation.css','backend/public/assets/editor-navigation.js','backend/public/assets/header-footer-editor.css','backend/public/assets/header-footer-editor.js','backend/public/assets/store-chrome.css','backend/public/assets/store-chrome.js','backend/templates/storefront/_chrome_header.html.twig','backend/templates/storefront/_layout.html.twig','backend/templates/tenant/_appearance_chrome_fields.html.twig','backend/templates/tenant/store_appearance.html.twig']};
profiles.fieldSpacing={base:'e72a954f91ab0fcd5ef4ea764aaf1bee5e8b3b3c',prefix:'shopsbox-editor-fields',files:['backend/public/assets/editor-navigation.css','backend/templates/tenant/store_appearance.html.twig']};
profiles.textareas={base:'408c5ba047a07043510622a926568b2ec1fc2248',prefix:'shopsbox-settings-textareas',files:['backend/public/assets/header-footer-editor.js','backend/templates/base.html.twig','backend/templates/tenant/_appearance_chrome_fields.html.twig','backend/templates/tenant/store_appearance.html.twig']};
profiles.sectionSave={base:'1aa8a35135cbc0f1df95e9d69c90a840c017b6df',prefix:'shopsbox-section-save',files:['backend/public/assets/appearance-history.js','backend/public/assets/editor-navigation.css','backend/public/assets/editor-navigation.js','backend/public/assets/merchant-page-editor.js','backend/templates/tenant/store_appearance.html.twig']};
profiles.ownerFeedback={base:'1aa8a35135cbc0f1df95e9d69c90a840c017b6df',prefix:'shopsbox-owner-feedback',count:913,newFiles:['folder','grid-2x2','list','lock-keyhole','user-round'].map(name=>'backend/public/assets/editor-icons/'+name+'.svg'),files:[
 ...['folder','grid-2x2','list','lock-keyhole','user-round'].map(name=>'backend/public/assets/editor-icons/'+name+'.svg'),
 ...['appearance-history.js','editor-navigation.css','editor-navigation.js','header-footer-editor.js','layout-media-picker.css','layout-media-picker.js','merchant-page-editor.js','store-appearance.js','store-chrome.css','store-chrome.js'].map(name=>'backend/public/assets/'+name),
 ...['flowers','gifts','cosmetics'].map(name=>'backend/resources/storefront-kits/'+name+'/kit.json'),
 ...['Commerce/Buyer/BuyerTwig.php','FileStorage/Presentation/Http/Controller/OwnerMediaFolderController.php','FileStorage/Presentation/Http/Controller/OwnerMediaLibraryController.php','Storefront/Application/TemplateDemoFactory.php','System/Presentation/Http/Controller/TemplateGalleryController.php','Tenant/Application/Service/StoreChromeNormalizer.php','Tenant/Application/Service/StorefrontKitCatalog.php','Tenant/Infrastructure/Persistence/Doctrine/StoreStarterContent.php','Tenant/Presentation/Http/Controller/StoreAppearanceController.php','Tenant/Presentation/Twig/StoreNavigationExtension.php'].map(name=>'backend/src/'+name),
 ...['storefront/_chrome_header.html.twig','storefront/_layout.html.twig','tenant/_appearance_chrome_fields.html.twig','tenant/_appearance_chrome_links.html.twig','tenant/_layout_media_picker.html.twig','tenant/store_appearance.html.twig'].map(name=>'backend/templates/'+name)
].concat(['backend/src/Tenant/Application/Service/LayoutDocumentNormalizer.php']).sort()};
profiles.sharedMedia={base:'39150b8e5a1cd15559e211b9f768f1c02e48ab98',prefix:'shopsbox-shared-media',baseCount:913,count:913,files:['backend/public/assets/layout-media-picker.js','backend/src/FileStorage/Application/SystemMediaCatalog.php','backend/src/FileStorage/Presentation/Http/Controller/OwnerMediaLibraryController.php','backend/src/Tenant/Application/Service/LayoutDocumentNormalizer.php','backend/src/Tenant/Application/UseCase/UpdateStoreAppearanceUseCase.php','backend/src/Tenant/Presentation/Http/Controller/StoreAppearanceController.php','backend/templates/tenant/store_appearance.html.twig']};
profiles.guidedLaunch={base:'7c5419b7c28dfdf39541687ace7ff888858bed15',prefix:'shopsbox-guided-launch',baseCount:913,count:920,files:require('./guided-launch-files.json').sort(),newFiles:['backend/public/assets/demo-products.js','backend/public/assets/store-launch.js','backend/src/Storefront/Presentation/Http/StoreIndexingListener.php','backend/src/Tenant/Infrastructure/Persistence/Doctrine/StoreIndexing.php','backend/src/Tenant/Presentation/Http/LaunchNavigationGuard.php','backend/templates/tenant/_guided_publication.html.twig','backend/templates/tenant/owner_launch.html.twig']};
profiles.guidedLaunch.autoload=true;
profiles.indexingMeta={base:'3b87ea5e48e360c4179dd8aa8323f55ae12a3086',prefix:'shopsbox-indexing-meta',baseCount:920,count:920,files:['backend/templates/storefront/home.html.twig','backend/templates/storefront/product.html.twig','backend/templates/storefront/products.html.twig']};
profiles.launchTour={base:'6b23b1e4f8d58a4151992aa5857c481802cc4152',prefix:'shopsbox-launch-tour',baseCount:920,count:920,files:[
 'backend/public/assets/owner-navigation.js','backend/public/assets/sitewidget-embed.js',
 'backend/src/System/Application/Service/OwnerHelpPages.php','backend/src/Tenant/Application/Service/StoreLaunchFlow.php','backend/src/Tenant/Presentation/Http/Controller/OwnerDashboardController.php','backend/src/Tenant/Presentation/Http/LaunchNavigationGuard.php',
 ...['_guided_publication','_owner_help_scripts','_owner_launch_state','_owner_layout','owner_launch','store_settings','store_start'].map(name=>'backend/templates/tenant/'+name+'.html.twig')
].sort()};
profiles.accountFirst={base:'1546c4b6db11c29338376c8b9347458c29cb4376',prefix:'shopsbox-account-first',baseCount:920,count:921,newFiles:['backend/templates/tenant/owner_account_setup.html.twig'],files:["backend/public/assets/store-appearance.js","backend/public/assets/store-launch.js","backend/src/Tenant/Application/Dto/RegisterOwnerInput.php","backend/src/Tenant/Application/Dto/StoreLaunchProgress.php","backend/src/Tenant/Application/Dto/UpdateStorePublicationInput.php","backend/src/Tenant/Application/Service/StoreLaunchFlow.php","backend/src/Tenant/Application/UseCase/RegisterOwnerUseCase.php","backend/src/Tenant/Application/UseCase/UpdateStorePublicationUseCase.php","backend/src/Tenant/Application/UseCase/UpdateStoreSettingsUseCase.php","backend/src/Tenant/Infrastructure/Persistence/Doctrine/Entity/Store.php","backend/src/Tenant/Infrastructure/Persistence/Doctrine/Repository/DoctrineOwnerRegistrationRepository.php","backend/src/Tenant/Infrastructure/Persistence/Doctrine/Repository/DoctrineStoreRepository.php","backend/src/Tenant/Infrastructure/Persistence/Doctrine/StoreStarterContent.php","backend/src/Tenant/Presentation/Http/Controller/StoreSettingsController.php","backend/src/Tenant/Presentation/Http/Form/RegisterOwnerForm.php","backend/src/Tenant/Presentation/Http/Form/UpdateStorePublicationForm.php","backend/src/Tenant/Presentation/Http/Form/UpdateStoreSettingsForm.php","backend/templates/tenant/_guided_publication.html.twig","backend/templates/tenant/owner_account_setup.html.twig","backend/templates/tenant/owner_launch.html.twig","backend/templates/tenant/register_owner.html.twig","backend/templates/tenant/store_appearance.html.twig","backend/templates/tenant/store_settings.html.twig"]};
profiles.twoStep={base:'07c51fb2f3b0a93af6bf99429e055c4176348939',prefix:'shopsbox-two-step',baseCount:921,count:921,files:["backend/public/assets/sitewidget-embed.js","backend/src/System/Application/Service/OwnerHelpPages.php","backend/src/Tenant/Application/Dto/StoreLaunchProgress.php","backend/src/Tenant/Application/Service/StoreLaunchFlow.php","backend/src/Tenant/Application/UseCase/UpdateStorePublicationUseCase.php","backend/src/Tenant/Infrastructure/Persistence/Doctrine/Entity/Store.php","backend/src/Tenant/Infrastructure/Persistence/Doctrine/StoreStarterContent.php","backend/src/Tenant/Presentation/Http/Controller/OwnerDashboardController.php","backend/src/Tenant/Presentation/Http/Controller/StoreAppearanceController.php","backend/src/Tenant/Presentation/Http/Controller/StorePublicationController.php","backend/src/Tenant/Presentation/Http/Controller/StoreSettingsController.php","backend/src/Tenant/Presentation/Http/LaunchNavigationGuard.php","backend/templates/tenant/_guided_publication.html.twig","backend/templates/tenant/_owner_help_scripts.html.twig","backend/templates/tenant/_owner_launch_state.html.twig","backend/templates/tenant/owner_account_setup.html.twig","backend/templates/tenant/owner_launch.html.twig","backend/templates/tenant/register_owner.html.twig","backend/templates/tenant/store_start.html.twig"]};
const nativeBuilderManifest=require('./native-builder-files.json');
profiles.nativeBuilder={base:'015c45e2bb5f74d4a67ad4cbddb007002faa4a3c',prefix:'shopsbox-native-builder',baseCount:921,count:nativeBuilderManifest.count,files:nativeBuilderManifest.files,newFiles:nativeBuilderManifest.newFiles,autoload:true,autoloadVerifier:'verify-native-builder-autoload.php',maintenance:true,manifestFinalized:nativeBuilderManifest.status==='ready',manifestCommit:nativeBuilderManifest.commit};
profiles.nativeBuilder.healthPaths=['market','mosaic','atelier','collections','story'].map(name=>'/templates/demo/flowers--flower-'+name);
profiles.nativeBuilder.healthAssets=[...new Set(['/assets/layout-media-elements.css','/assets/storefront-compositions.css','/assets/storefront-compositions.js',...nativeBuilderManifest.newFiles.filter(file=>/^backend\/public\/assets\/.*\.(?:css|js)$/.test(file)).map(file=>file.slice('backend/public'.length))])].sort();
profiles.builderControls={
 base:'0e3d6da9a573ab63920bf06d31861c9d98e68c46',prefix:'shopsbox-builder-controls',baseCount:936,count:936,maintenance:true,
 files:[
  'backend/public/assets/appearance-canvas.css',
  'backend/public/assets/appearance-history.js',
  'backend/public/assets/editor-navigation.css',
  'backend/public/assets/editor-navigation.js',
  'backend/public/assets/layout-canvas.css',
  'backend/public/assets/layout-editor.js',
  'backend/public/assets/layout-structure.js',
  'backend/public/assets/page-layout-editor.js',
  'backend/templates/tenant/appearance_canvas.html.twig',
  'backend/templates/tenant/merchant_page_canvas.html.twig',
  'backend/templates/tenant/store_appearance.html.twig',
 ],
 healthPaths:['/templates/demo/flowers--flower-market'],
};
profiles.builderControls.healthAssets=profiles.builderControls.files.filter(file=>file.startsWith('backend/public/')).map(file=>file.slice('backend/public'.length));
profiles.builderCommerce={
 base:'74d66b8eac529d02ba6b746202716a13feda6c40',prefix:'shopsbox-builder-commerce',baseCount:936,count:937,maintenance:true,
 cacheBeforeTwigLint:true,
 files:[
  'backend/public/assets/appearance-live-preview.js',
  'backend/public/assets/editor-navigation.css',
  'backend/public/assets/editor-navigation.js',
  'backend/public/assets/layout-editor.js',
  'backend/public/assets/layout-preflight.js',
  'backend/public/assets/layout-structure.js',
  'backend/public/assets/page-layout-editor.js',
  'backend/src/Storefront/Presentation/Twig/TemplateSectionsExtension.php',
  'backend/src/Tenant/Application/Service/LayoutDocumentNormalizer.php',
  'backend/src/Tenant/Application/Service/LegacyThemeLayoutConverter.php',
  'backend/templates/storefront/_catalog_component.html.twig',
  'backend/templates/storefront/_embedded_catalog.html.twig',
  'backend/templates/storefront/_layout.html.twig',
  'backend/templates/storefront/_layout_section.html.twig',
  'backend/templates/storefront/home.html.twig',
  'backend/templates/storefront/product.html.twig',
  'backend/templates/storefront/products.html.twig',
  'backend/templates/tenant/_appearance_product_block.html.twig',
  'backend/templates/tenant/store_appearance.html.twig',
 ],
 newFiles:['backend/templates/storefront/_embedded_catalog.html.twig'],
 healthPaths:['/templates/demo/flowers--flower-market','/templates/demo/flowers--flower-market/products','/templates/demo/flowers--flower-market/products/rozy-tihoye-priznanie'],
};
profiles.builderCommerce.healthAssets=profiles.builderCommerce.files.filter(file=>file.startsWith('backend/public/')).map(file=>file.slice('backend/public'.length));
profiles.builderPages={
 base:'ea56d808e3e292941ccfa1dc31b94e8d77e5fafa',prefix:'shopsbox-builder-pages',baseCount:937,count:937,maintenance:true,
 cacheBeforeTwigLint:true,
 files:[
  'backend/public/assets/editor-navigation.js',
  'backend/public/assets/layout-editor.js',
  'backend/public/assets/layout-preflight.js',
  'backend/public/assets/merchant-page-editor.css',
  'backend/public/assets/merchant-page-editor.js',
  'backend/public/assets/page-layout-editor.js',
  'backend/src/Tenant/Application/Service/LayoutDocumentNormalizer.php',
  'backend/src/Tenant/Application/Service/MerchantPageLayout.php',
  'backend/src/Tenant/Presentation/Http/Controller/MerchantPageEditorController.php',
  'backend/templates/storefront/_layout_section.html.twig',
  'backend/templates/storefront/merchant_page.html.twig',
  'backend/templates/tenant/store_appearance.html.twig',
 ],
 healthPaths:profiles.builderCommerce.healthPaths,
};
profiles.builderPages.healthAssets=profiles.builderPages.files.filter(file=>file.startsWith('backend/public/')).map(file=>file.slice('backend/public'.length));
profiles.builderCart={
 base:'4b4ae688cad9302325dd9a2f4f90ff1a98a9078e',prefix:'shopsbox-builder-cart',baseCount:937,count:937,maintenance:true,
 cacheBeforeTwigLint:true,
 files:[
  'backend/public/assets/appearance-live-preview.js',
  'backend/public/assets/editor-navigation.js',
  'backend/public/assets/layout-editor.js',
  'backend/public/assets/layout-preflight.js',
  'backend/public/assets/layout-structure.js',
  'backend/src/Tenant/Application/Service/LayoutDocumentNormalizer.php',
  'backend/src/Tenant/Presentation/Http/Controller/StoreAppearanceController.php',
  'backend/templates/storefront/_layout_section.html.twig',
  'backend/templates/storefront/cart.html.twig',
  'backend/templates/tenant/store_appearance.html.twig',
 ],
 healthPaths:profiles.builderCommerce.healthPaths,
};
profiles.builderCart.healthAssets=profiles.builderCart.files.filter(file=>file.startsWith('backend/public/')).map(file=>file.slice('backend/public'.length));
profiles.templateLayout={
 base:'b248b97b56cd98a321888e1f70d1cb7332f93cb1',prefix:'shopsbox-template-layout',baseCount:937,count:937,maintenance:true,
 cacheBeforeTwigLint:true,
 files:[
  'backend/public/assets/appearance-design.js',
  'backend/public/assets/appearance-live-preview.js',
  'backend/public/assets/editor-navigation.js',
  'backend/public/assets/layout-editor.js',
  'backend/public/assets/layout-preflight.js',
  'backend/public/assets/store-chrome.css',
  'backend/src/Tenant/Application/Dto/UpdateStoreAppearanceInput.php',
  'backend/src/Tenant/Application/Service/LayoutDocumentNormalizer.php',
  'backend/src/Tenant/Application/Service/StoreChromeNormalizer.php',
  'backend/src/Tenant/Application/Service/StoreDesignTokens.php',
  'backend/src/Tenant/Application/Service/StorefrontKitBlueprint.php',
  'backend/src/Tenant/Application/UseCase/UpdateStoreAppearanceUseCase.php',
  'backend/src/Tenant/Presentation/Http/Controller/StoreAppearanceController.php',
  'backend/src/Tenant/Presentation/Http/Form/UpdateStoreAppearanceForm.php',
  'backend/templates/storefront/_chrome_footer.html.twig',
  'backend/templates/storefront/_chrome_header.html.twig',
  'backend/templates/storefront/_layout.html.twig',
  'backend/templates/tenant/_appearance_chrome_fields.html.twig',
  'backend/templates/tenant/_appearance_design.html.twig',
  'backend/templates/tenant/store_appearance.html.twig',
 ],
 healthPaths:profiles.builderCommerce.healthPaths,
};
profiles.templateLayout.healthAssets=profiles.templateLayout.files.filter(file=>file.startsWith('backend/public/')).map(file=>file.slice('backend/public'.length));
profiles.sharedPositions={
 base:'691727b8afe5f2e686a27eb0ff504cf23e6b4272',prefix:'shopsbox-shared-positions',baseCount:937,count:937,maintenance:true,
 cacheBeforeTwigLint:true,
 files:[
  'backend/public/assets/appearance-live-preview.js',
  'backend/public/assets/editor-navigation.js',
  'backend/public/assets/layout-editor.js',
  'backend/public/assets/layout-preflight.js',
  'backend/public/assets/store-chrome.css',
  'backend/src/Tenant/Application/Service/LayoutDocumentNormalizer.php',
  'backend/src/Tenant/Application/Service/LegacyThemeLayoutConverter.php',
  'backend/src/Tenant/Application/UseCase/UpdateStoreAppearanceUseCase.php',
  'backend/src/Tenant/Presentation/Http/Controller/StoreAppearanceController.php',
  'backend/templates/storefront/_chrome_footer.html.twig',
  'backend/templates/storefront/_layout.html.twig',
  'backend/templates/storefront/_layout_section.html.twig',
  'backend/templates/tenant/store_appearance.html.twig',
 ],
 healthPaths:profiles.builderCommerce.healthPaths,
};
profiles.sharedPositions.healthAssets=profiles.sharedPositions.files.filter(file=>file.startsWith('backend/public/')).map(file=>file.slice('backend/public'.length));
profiles.footerTree={
 base:'1515df040ad29494a43f3a9229937ac4475ab7b7',prefix:'shopsbox-footer-tree',baseCount:937,count:937,maintenance:true,
 cacheBeforeTwigLint:true,
 files:[
  'backend/public/assets/editor-navigation.css',
  'backend/public/assets/editor-navigation.js',
  'backend/public/assets/layout-structure.js',
  'backend/src/Tenant/Application/Service/LayoutDocumentNormalizer.php',
  'backend/src/Tenant/Application/Service/LegacyThemeLayoutConverter.php',
  'backend/templates/tenant/store_appearance.html.twig',
 ],
 healthPaths:profiles.builderCommerce.healthPaths,
};
profiles.footerTree.healthAssets=profiles.footerTree.files.filter(file=>file.startsWith('backend/public/')).map(file=>file.slice('backend/public'.length));
profiles.positionedHeader={
 base:'026ebf013e45ef7d3e9d253ad3048805e4b91212',prefix:'shopsbox-positioned-header',baseCount:937,count:938,maintenance:true,
 cacheBeforeTwigLint:true,
 files:[
  'backend/public/assets/appearance-canvas.css',
  'backend/public/assets/editor-navigation.css',
  'backend/public/assets/editor-navigation.js',
  'backend/public/assets/header-footer-editor.css',
  'backend/public/assets/header-footer-editor.js',
  'backend/public/assets/layout-editor.css',
  'backend/public/assets/layout-editor.js',
  'backend/public/assets/responsive-menu.js',
  'backend/public/assets/store-chrome.css',
  'backend/public/assets/store-chrome.js',
  'backend/src/Tenant/Application/Service/LayoutDocumentNormalizer.php',
  'backend/src/Tenant/Application/Service/StoreChromeNormalizer.php',
  'backend/src/Tenant/Application/UseCase/UpdateStoreAppearanceUseCase.php',
  'backend/src/Tenant/Presentation/Http/Controller/StoreAppearanceController.php',
  'backend/templates/base.html.twig',
  'backend/templates/storefront/_chrome_footer.html.twig',
  'backend/templates/storefront/_chrome_header.html.twig',
  'backend/templates/storefront/_layout.html.twig',
  'backend/templates/storefront/_layout_section.html.twig',
  'backend/templates/tenant/_appearance_design.html.twig',
  'backend/templates/tenant/_appearance_header_positions.html.twig',
  'backend/templates/tenant/appearance_canvas.html.twig',
  'backend/templates/tenant/merchant_page_canvas.html.twig',
  'backend/templates/tenant/store_appearance.html.twig',
 ],
 newFiles:['backend/templates/tenant/_appearance_header_positions.html.twig'],
 healthPaths:profiles.builderCommerce.healthPaths,
};
profiles.positionedHeader.healthAssets=profiles.positionedHeader.files.filter(file=>file.startsWith('backend/public/')).map(file=>file.slice('backend/public'.length));
profiles.headerGrid={
 base:'58a778c964e6a076f71b70654e32594a20670dbb',prefix:'shopsbox-header-grid',baseCount:938,count:938,maintenance:true,
 cacheBeforeTwigLint:true,
 files:[
  'backend/public/assets/editor-navigation.js',
  'backend/public/assets/header-footer-editor.css',
  'backend/public/assets/header-footer-editor.js',
  'backend/public/assets/layout-blocks.css',
  'backend/public/assets/layout-editor.css',
  'backend/public/assets/layout-editor.js',
  'backend/public/assets/layout-preflight.js',
  'backend/public/assets/layout-structure.js',
  'backend/public/assets/store-chrome.css',
  'backend/public/assets/store-chrome.js',
  'backend/src/Tenant/Application/Service/LayoutDocumentNormalizer.php',
  'backend/src/Tenant/Application/Service/StoreChromeNormalizer.php',
  'backend/templates/storefront/_chrome_header.html.twig',
  'backend/templates/storefront/_layout.html.twig',
  'backend/templates/storefront/_layout_section.html.twig',
  'backend/templates/tenant/_appearance_header_positions.html.twig',
  'backend/templates/tenant/store_appearance.html.twig',
 ],
 healthPaths:profiles.builderCommerce.healthPaths,
};
profiles.headerGrid.healthAssets=profiles.headerGrid.files.filter(file=>file.startsWith('backend/public/')).map(file=>file.slice('backend/public'.length));
profiles.directHeader={
 base:'5cd0c01a495a0801e1167ae0110defe3d7e4acbd',prefix:'shopsbox-direct-header',baseCount:938,count:938,maintenance:true,
 cacheBeforeTwigLint:true,
 files:[
  'backend/public/assets/editor-navigation.js',
  'backend/public/assets/header-footer-editor.css',
  'backend/public/assets/header-footer-editor.js',
  'backend/public/assets/layout-editor.js',
  'backend/templates/tenant/_appearance_header_positions.html.twig',
  'backend/templates/tenant/store_appearance.html.twig',
 ],
 healthPaths:profiles.builderCommerce.healthPaths,
};
profiles.directHeader.healthAssets=profiles.directHeader.files.filter(file=>file.startsWith('backend/public/')).map(file=>file.slice('backend/public'.length));
const resolveAutoloadVerifier=profile=>{const file=profile.autoloadVerifier??'verify-guided-launch-autoload.php';if(typeof file!=='string'||!/^verify-[a-z0-9-]+-autoload\.php$/.test(file))throw Error('Invalid autoload verifier');return file;};
const assertReleaseManifest=profile=>{
 if(profile.manifestFinalized===false)throw Error('Release manifest is not finalized; regenerate native-builder-files.json after the candidate commit');
 if(profile.manifestFinalized!==true)return;
 const validList=items=>Array.isArray(items)&&items.every(file=>typeof file==='string'&&/^backend\/(?:[a-zA-Z0-9_.-]+\/)*[a-zA-Z0-9_.-]+$/.test(file)&&!file.split('/').some(part=>part==='.'||part==='..'))&&new Set(items).size===items.length&&items.join('\n')===[...items].sort().join('\n');
 if(!validList(profile.files)||profile.files.length===0||!validList(profile.newFiles)||profile.newFiles.some(file=>!profile.files.includes(file))||!Number.isInteger(profile.count)||profile.count!==profile.baseCount+profile.newFiles.length||!/^[a-f0-9]{40}$/.test(profile.manifestCommit??''))throw Error('Invalid finalized release manifest');
};
function main(argv=process.argv){
const profile=profiles[argv[3]??'button'];if(!profile)throw Error('Unknown release profile');
assertReleaseManifest(profile);
const autoloadVerifier=resolveAutoloadVerifier(profile);
const maintenance=profile.maintenance===true;
const healthPaths=profile.healthPaths??[],healthAssets=profile.healthAssets??[];
for(const paths of [healthPaths,healthAssets])if(!Array.isArray(paths)||paths.some(value=>typeof value!=='string'||!/^\/[a-zA-Z0-9/_.?=&%~-]+$/.test(value)||value.startsWith('//')||value.split(/[/?]/).includes('..')))throw Error('Invalid internal health path');
const profileHealth=healthPaths.length>0||healthAssets.length>0;
const root=path.resolve(__dirname,'../..'),out=path.join(root,'backend/var/'+profile.prefix+'-release');fs.mkdirSync(out,{recursive:true});
const base=profile.base,ssh='C:/Windows/System32/OpenSSH/ssh.exe',scp='C:/Windows/System32/OpenSSH/scp.exe',host='root@95.81.114.115';
const g=args=>execFileSync('git',['-C',root,...args],{encoding:'utf8'}),action=argv[2];
const transfer=(source,target)=>execFileSync(scp,['-q','-o','BatchMode=yes','-o','ConnectTimeout=10','-o','ServerAliveInterval=10','-o','ServerAliveCountMax=2',source,target],{stdio:['ignore','inherit','inherit'],timeout:90000});
const common=String.raw`set -Eeuo pipefail
umask 077
stage=$1 commit=$2 base=$3 prefix=$4
root=/srv/apps/shopsbox app=/srv/apps/shopsbox/backend repo=/srv/repos/shopsbox.git
files=(${profile.files.join(' ')})
newfiles=(${(profile.newFiles||[]).join(' ')})
autoload_files=(${profile.autoload?'backend/vendor/composer/autoload_classmap.php backend/vendor/composer/autoload_static.php':''})
runtime=(backend/src backend/templates backend/config backend/public backend/migrations backend/resources backend/composer.json backend/composer.lock backend/symfony.lock)
g(){ git --git-dir="$repo" "$@"; }
console(){ docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php bin/console "$@" --env=prod --no-debug --no-interaction; }
tree(){ local snapshot="$stage/tree-$1" manifest="$stage/tree-$1.sha256" path expected=${profile.baseCount||908};if test "$1" != "$base";then expected=${profile.count||908};fi;if test ! -f "$manifest";then mkdir -m700 "$snapshot";g archive "$1" backend | tar -x -C "$snapshot";while IFS= read -r path;do test "$path" = backend/config/services_test.yaml && continue;(cd "$snapshot";sha256sum "$path");done < <(g ls-tree -r --name-only "$1" -- "\${runtime[@]}") > "$manifest";fi;test "$(wc -l < "$manifest")" = "$expected";(cd "$root";sha256sum -c "$manifest" >/dev/null);echo "PASS $expected exact runtime files"; }
isnew(){ local item;for item in "\${newfiles[@]}";do test "$item" = "$1" && return 0;done;return 1; }
publish(){ local tmp;tmp=$(mktemp "$(dirname "$root/$2")/.start-button.XXXXXXXX");install -m644 "$1" "$tmp";if test -f "$root/$2";then chown --reference="$root/$2" "$tmp";chmod --reference="$root/$2" "$tmp";else isnew "$2";chown --reference="$(dirname "$root/$2")" "$tmp";fi;mv -fT "$tmp" "$root/$2"; }
exec 9>"$app/var/shopsbox-git-deploy.lock";flock -n 9
test "$stage" = "/root/$prefix-\${commit:0:12}"
test "$(g rev-parse refs/heads/production)" = "$base"
test ! -e "$app/var/editor-maintenance.flag"
for path in "\${files[@]}";do test ! -L "$root/$path";done
tree "$base"
`;
const run=(c,script)=>execFileSync(ssh,['-o','BatchMode=yes','-o','ConnectTimeout=10',host,'bash','-s','--',c.stage,c.commit,base,profile.prefix],{input:script.replace(/\r/g,'').replace(/\\\$/g,'$')+'\n',encoding:'utf8',timeout:180000,maxBuffer:1000000});
if(action==='prepare'){
 const commit=g(['rev-parse','HEAD']).trim(),c={commit,stage:'/root/'+profile.prefix+'-'+commit.slice(0,12)};
 if(profile.manifestCommit&&profile.manifestCommit!==commit)throw Error('Release manifest commit does not match HEAD');
 fs.writeFileSync(path.join(out,'candidate.json'),JSON.stringify(c));g(['bundle','create',path.join(out,'release.bundle'),base+'..HEAD']);
 run(c,'set -eu\ntest ! -e "$1"\ninstall -d -m700 "$1"\n');transfer(path.join(out,'release.bundle'),host+':'+c.stage+'/release.bundle');
 console.log(run(c,common+String.raw`g fetch "$stage/release.bundle" "HEAD:refs/heads/staged-$prefix-\${commit:0:12}"
g diff --name-only "$base" "$commit" -- "\${runtime[@]}" > "$stage/runtime.txt"
printf '%s\n' "\${files[@]}" | cmp -s - "$stage/runtime.txt"
mkdir -m700 "$stage/backup" "$stage/candidate"
for path in "\${files[@]}";do if isnew "$path";then test ! -e "$root/$path";else mkdir -p "$stage/backup/$(dirname "$path")";cp -p "$root/$path" "$stage/backup/$path";fi;done
cp "$app/var/deployed-release.json" "$stage/backup/deployed-release.json"
sha256sum "$app/.env.local" "$app/.env.prod.local" "$app/var/private/sitewidget-help-token" "$app/var/private/service-information.json" > "$stage/backup/protected.sha256"
g archive "$commit" "\${files[@]}" | tar -x -C "$stage/candidate"
${profile.autoload?String.raw`mkdir -m700 "$stage/project"
g archive "$commit" backend/src backend/composer.json backend/composer.lock backend/symfony.lock | tar -x -C "$stage/project"
cp -a "$app/vendor" "$stage/project/backend/vendor"
g show "$commit:ops/releases/${autoloadVerifier}" > "$stage/verify-autoload.php"
image=$(docker inspect --format '{{.Image}}' projects-shopsbox-1)
docker run --rm --network none --entrypoint php -e COMPOSER_ALLOW_SUPERUSER=1 --mount "type=bind,source=$stage/project,target=/var/www/shopsbox" -w /var/www/shopsbox/backend "$image" /usr/local/bin/composer dump-autoload --classmap-authoritative --no-dev --no-scripts --no-plugins --no-interaction
docker run --rm --network none --entrypoint php --mount "type=bind,source=$stage/project,target=/var/www/shopsbox,readonly" --mount "type=bind,source=$app/vendor,target=/baseline/vendor,readonly" --mount "type=bind,source=$stage/verify-autoload.php,target=/verify.php,readonly" -w /var/www/shopsbox/backend "$image" /verify.php /baseline /var/www/shopsbox/backend
for path in "\${autoload_files[@]}";do mkdir -p "$stage/backup/$(dirname "$path")" "$stage/candidate/$(dirname "$path")";cp -p "$root/$path" "$stage/backup/$path";cp "$stage/project/$path" "$stage/candidate/$path";done
sha256sum "$app/vendor/composer/autoload_classmap.php" "$app/vendor/composer/autoload_static.php" > "$stage/autoload-before.sha256"
`:''}
tar -czf "$stage/backup.tar.gz" -C "$stage" backup
sha256sum "$stage/backup.tar.gz" > "$stage/backup.tar.gz.sha256"
echo 'PASS scoped UI backup and preflight'
`));
 for(const name of ['backup.tar.gz','backup.tar.gz.sha256'])transfer(host+':'+c.stage+'/'+name,path.join(out,name));
 const hash=crypto.createHash('sha256').update(fs.readFileSync(path.join(out,'backup.tar.gz'))).digest('hex');if(hash!==fs.readFileSync(path.join(out,'backup.tar.gz.sha256'),'utf8').split(/\s/)[0])throw Error('Backup hash mismatch');fs.writeFileSync(path.join(out,'verified-hash.txt'),hash);console.log('PASS downloaded backup '+hash);
}else if(action==='apply'){
 const c=JSON.parse(fs.readFileSync(path.join(out,'candidate.json'),'utf8')),hash=fs.readFileSync(path.join(out,'verified-hash.txt'),'utf8');if(!/^[a-f0-9]{64}$/.test(hash))throw Error('Invalid hash');
 if(profile.manifestCommit&&profile.manifestCommit!==c.commit)throw Error('Release manifest commit does not match prepared candidate');
const receipt=run(c,common+`test "$(sha256sum "$stage/backup.tar.gz" | cut -d' ' -f1)" = ${hash}\n`+String.raw`sha256sum -c "$stage/backup/protected.sha256" >/dev/null
${profileHealth?String.raw`health_paths=(${healthPaths.map(value=>"'"+value+"'").join(' ')})
health_assets=(${healthAssets.map(value=>"'"+value+"'").join(' ')})
profile_health(){
 local health_path health_body health_status
 health_body=$(mktemp "$stage/health-body.XXXXXXXX")
 for health_path in "\${health_paths[@]}";do
  health_status=$(curl -sS --connect-timeout 3 --max-time 30 -H 'Host: shopsbox.ru' -o "$health_body" -w '%{http_code}' "http://127.0.0.1:8082$health_path") || return 1
  test "$health_status" = 200
  docker exec -i -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php -r '$dom=new DOMDocument();libxml_use_internal_errors(true);if(!$dom->loadHTML(stream_get_contents(STDIN),LIBXML_NONET))exit(1);$xpath=new DOMXPath($dom);$h=$xpath->query("//h1");if($h->length!==1||trim($h->item(0)->textContent)===""||$xpath->query("//*[@data-layout-section]")->length===0)exit(1);' < "$health_body"
  echo "PASS native demo render $health_path"
 done
 for health_path in "\${health_assets[@]}";do
  health_status=$(curl -sS --connect-timeout 3 --max-time 30 -H 'Host: shopsbox.ru' -o "$health_body" -w '%{http_code}' "http://127.0.0.1:8082$health_path") || return 1
  test "$health_status" = 200
  cmp -s "$health_body" "$app/public$health_path"
  echo "PASS exact public asset $health_path"
 done
 rm -- "$health_body"
}
`:''}
${maintenance?String.raw`if test -f "$stage/autoload-before.sha256";then sha256sum -c "$stage/autoload-before.sha256" >/dev/null;fi
maintenance_flag="$app/var/editor-maintenance.flag"
maintenance_held=0 publication_started=0
maintenance_matches(){ test -f "$maintenance_flag" && test ! -L "$maintenance_flag" && printf '%s\n' "$commit" | cmp -s - "$maintenance_flag"; }
maintenance_on(){
 if (set -o noclobber;printf '%s\n' "$commit" > "$maintenance_flag");then maintenance_held=1;else return 1;fi
}
maintenance_off(){ maintenance_matches || return 1;rm -- "$maintenance_flag";maintenance_held=0; }
maintenance_hold(){
 if maintenance_matches;then maintenance_held=1;elif test ! -e "$maintenance_flag" && test ! -L "$maintenance_flag";then maintenance_on;else return 1;fi
}
maintenance_health(){ local status;status=$(curl -sS --connect-timeout 3 --max-time 30 -H 'Host: shopsbox.ru' -o /dev/null -w '%{http_code}' http://127.0.0.1:8082/register) || return 1;test "$status" = 200; }
maintenance_public_health(){ local status;status=$(curl -sS --max-time 30 --resolve shopsbox.ru:443:127.0.0.1 -o /dev/null -w '%{http_code}' https://shopsbox.ru/register) || return 1;test "$status" = 200; }
rollback(){
 trap - ERR INT TERM
 if test "$publication_started" = 0;then
  if test "$maintenance_held" = 1;then maintenance_health && maintenance_off || exit 1;fi
  exit 1
 fi
 maintenance_hold || { echo 'Rollback blocked by a foreign maintenance flag' >&2;exit 1; }
 for path in "\${files[@]}" "\${autoload_files[@]}";do if isnew "$path";then rm -f -- "$root/$path";else publish "$stage/backup/$path" "$path";fi;done
 console cache:clear || exit 1
 cp "$stage/backup/deployed-release.json" "$app/var/deployed-release.json" || exit 1
 if test "$(g rev-parse refs/heads/production)" = "$commit";then g update-ref refs/heads/production "$base" "$commit" || exit 1;fi
 tree "$base"
 sha256sum -c "$stage/backup/protected.sha256" >/dev/null || exit 1
 maintenance_health && maintenance_off || exit 1
 if ! maintenance_public_health;then maintenance_hold || echo 'Cannot reacquire maintenance after rollback health failure' >&2;exit 1;fi
 exit 1
}`:String.raw`rollback(){ trap - ERR INT TERM;for path in "\${files[@]}" "\${autoload_files[@]}";do if isnew "$path";then rm -f -- "$root/$path";else publish "$stage/backup/$path" "$path";fi;done;console cache:clear;cp "$stage/backup/deployed-release.json" "$app/var/deployed-release.json";if test "$(g rev-parse refs/heads/production)" = "$commit";then g update-ref refs/heads/production "$base" "$commit";fi;tree "$base";exit 1; }`}
trap rollback ERR INT TERM
${maintenance?String.raw`maintenance_on
publication_started=1`:String.raw`if test -f "$stage/autoload-before.sha256";then sha256sum -c "$stage/autoload-before.sha256" >/dev/null;fi`}
for path in "\${files[@]}" "\${autoload_files[@]}";do publish "$stage/candidate/$path" "$path";done
for path in "\${files[@]}";do case "$path" in *.php) docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php -l "\${path#backend/}";; esac;done
${profile.cacheBeforeTwigLint?'console cache:clear;console lint:twig templates':'console lint:twig templates;console cache:clear'}
tree "$commit";sha256sum -c "$stage/backup/protected.sha256" >/dev/null
for path in "\${autoload_files[@]}";do cmp -s "$root/$path" "$stage/candidate/$path";done
${maintenance?'maintenance_health':String.raw`test "$(curl -sS --max-time 30 --resolve shopsbox.ru:443:127.0.0.1 -o /dev/null -w '%{http_code}' https://shopsbox.ru/register)" = 200`}
${profileHealth?'profile_health\n':''}g update-ref refs/heads/production "$commit" "$base"
docker exec -i -u root -w /var/www/shopsbox/backend projects-shopsbox-1 php /dev/stdin "$commit" "$base" "$prefix" <<'PHP'
<?php
$p='var/deployed-release.json';$d=json_decode(file_get_contents($p),true,512,JSON_THROW_ON_ERROR);$d['commit']=$argv[1];$d['baseline']=$argv[2];$d['published_at']=gmdate('Y-m-d\TH:i:s\Z');$d[$argv[3]]=true;$t=$p.'.start-button-tmp';file_put_contents($t,json_encode($d,JSON_THROW_ON_ERROR)."\n");chmod($t,0644);rename($t,$p);
PHP
${maintenance?String.raw`maintenance_off
maintenance_public_health
`:''}trap - ERR INT TERM
echo "PASS $prefix $commit; no database, dependencies or worker changes"
`);fs.writeFileSync(path.join(out,'receipt.txt'),receipt);console.log(receipt);
}else throw Error('Use prepare or apply');
}
module.exports={profiles,resolveAutoloadVerifier,assertReleaseManifest,main};
if(require.main===module)main();
