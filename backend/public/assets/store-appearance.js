(() => {
    const dismissedNotices = new Set();
    const initialize = (editor = document.querySelector('[data-appearance-editor]')) => {
    const frame = editor?.querySelector('[data-appearance-frame]');
    if (!editor || !frame) return;
    const noticeKey = notice => editor.dataset.storeId + ':' + notice.dataset.editorNotice;
    const storedNotice = notice => {try {return notice.hasAttribute('data-editor-notice-persist') && localStorage.getItem('shopsbox-editor-notice:'+noticeKey(notice))==='dismissed';} catch (_) {return false;}};
    editor.querySelectorAll('[data-editor-notice]').forEach(notice => { if (dismissedNotices.has(noticeKey(notice)) || storedNotice(notice)) notice.remove(); });
    editor.addEventListener('click', event => {
        const close = event.target.closest('[data-editor-notice-close]');
        if (!close) return;
        const notice = close.closest('[data-editor-notice]');
        if (notice.hasAttribute('data-editor-notice-persist')) try {localStorage.setItem('shopsbox-editor-notice:'+noticeKey(notice),'dismissed');} catch (_) { /* Dismissal still works without browser storage. */ }
        dismissedNotices.add(noticeKey(notice)); notice.remove();
        const heading = editor.querySelector('[data-navigation-title]'); heading?.setAttribute('tabindex', '-1'); heading?.focus({ preventScroll: true });
    });
    const previewChanged = () => editor.dispatchEvent(new Event('appearance:change'));

    const slides = editor.querySelector('[data-hero-slides]');
    const slideTemplate = editor.querySelector('[data-slide-template]');
    const addSlide = editor.querySelector('[data-slide-add]');
    const showStoreNameWithLogo = editor.querySelector('[name="show_store_name_with_logo"]');
    const productBlockEditors = editor.querySelector('[data-product-block-editors]');
    const productBlockTemplate = editor.querySelector('[data-product-block-template]');
    const sectionOptions = editor.querySelector('.section-options');
    const heroFixed = () => (editor.querySelector('[name="home_layout"]')?.value || 'classic') === 'classic';
    const heroOptional = () => editor.querySelector('[name="home_layout"]')?.value === 'free';
    const blockLibrary = editor.querySelector('[data-preview-block-library]');
    const previewStage = editor.querySelector('[data-preview-stage]');
    const blockDialog = editor.querySelector('[data-block-library-dialog]');
    const mediaPickerDialog = editor.querySelector('[data-media-picker-dialog]');
    const editorTabs = [...editor.querySelectorAll('[data-editor-tab]')];
    const sectionControl = (name) => sectionOptions.querySelector(`[data-section-control="${name}"]`);
    const sectionEnabled = (control) => control.querySelector('input[type="checkbox"]').checked;
    const slideElements = () => [...slides.querySelectorAll('[data-hero-slide]')];
    const field = (slide, name) => slide.querySelector(`[data-slide-field="${name}"]`);
    const previewSlideElements = () => slideElements().filter((slide) => field(slide, 'title').value.trim() !== '');
    let activeSlide = slideElements()[0] || null;
    let mediaPickerTarget = null;

    const mediaInfo = (value) => {
        const option = [...mediaPickerDialog.querySelectorAll('[data-media-option]')]
            .find((item) => item.dataset.mediaValue === value);
        return {
            url: option?.dataset.mediaUrl || '',
            system: option?.dataset.mediaSystem === '1',
        };
    };

    const setSlideExpanded = (slide, expanded) => {
        slide.querySelector('[data-slide-body]').hidden = !expanded;
        slide.querySelector('[data-slide-select]').setAttribute('aria-expanded', String(expanded));
    };

    const selectSlide = (slide, expand = false) => {
        if (!slide) return;
        activeSlide = slide;
        slideElements().forEach((item) => {
            item.classList.toggle('is-active', item === slide);
            if (expand) setSlideExpanded(item, item === slide);
        });
        updateHeroPreview();
    };

    const updateHeroPreview = previewChanged;

    const updateSlideImage = (slide) => {
        const imageUrl = field(slide, 'image_id').selectedOptions[0]?.dataset.imageUrl || '';
        const imageWrap = slide.querySelector('[data-slide-image]');
        imageWrap.hidden = imageUrl === '';
        if (imageUrl !== '') imageWrap.querySelector('img').src = imageUrl;
    };

    const renumberSlides = () => {
        const items = slideElements();
        items.forEach((slide, index) => {
            slide.querySelector('[data-slide-number]').textContent = `Слайд ${index + 1}`;
            slide.querySelector('[data-slide-summary]').textContent = field(slide, 'title').value.trim() || 'Без заголовка';
            slide.querySelectorAll('[name]').forEach((input) => {
                input.name = input.name.replace(/hero_slides\[\d+]/, `hero_slides[${index}]`);
            });
            slide.querySelector('[data-slide-up]').disabled = index === 0;
            slide.querySelector('[data-slide-down]').disabled = index === items.length - 1;
            slide.querySelector('[data-slide-remove]').disabled = items.length === 1;
        });
        addSlide.disabled = items.length >= 5;
        addSlide.textContent = items.length >= 5 ? 'Добавлено максимум 5 слайдов' : 'Добавить слайд';
        if (!activeSlide || !slides.contains(activeSlide)) activeSlide = items[0] || null;
        updateHeroPreview();
    };

    const productBlocks = () => [...productBlockEditors.querySelectorAll('[data-product-block]')];

    const updateProductBlock = (block) => {
        const title = block.querySelector('[data-product-title]').value.trim() || 'Товары';
        const layout = block.querySelector('[data-product-layout]').value;
        block.querySelector('[data-product-carousel-settings]').hidden = layout !== 'carousel';
        block.querySelector('[data-product-block-legend]').textContent = title;
        const control = sectionControl(`product:${block.dataset.productBlockId}`);
        if (control) control.querySelector('[data-section-label]').textContent = title;
        previewChanged();
    };

    const updateProductSource = (block) => {
        const source = block.querySelector('[data-product-source]').value;
        block.querySelectorAll('[data-product-source-panel]').forEach((panel) => {
            panel.hidden = panel.dataset.productSourcePanel !== source;
        });
    };

    const createProductSectionControl = (id, title) => {
        const control = document.createElement('div');
        control.className = 'section-option';
        control.dataset.sectionControl = `product:${id}`;
        control.innerHTML = `<span class="section-drag-handle" draggable="true" title="Перетащить блок" aria-label="Перетащить блок">↕</span><label><input type="checkbox" name="enabled_sections[]" value="product:${id}" checked><span data-section-label></span></label><select class="section-position" name="section_positions[product:${id}]" aria-label="Порядок товарного блока"></select><button type="button" class="icon-button" data-section-up aria-label="Переместить товарный блок выше">↑</button><button type="button" class="icon-button" data-section-down aria-label="Переместить товарный блок ниже">↓</button>`;
        control.querySelector('[data-section-label]').textContent = title;
        sectionOptions.appendChild(control);
        return control;
    };

    const renumberProductBlocks = () => {
        const blocks = productBlocks();
        blocks.forEach((block) => {
            block.querySelector('[data-product-block-remove]').disabled = blocks.length === 1;
            updateProductBlock(block);
            updateProductSource(block);
        });
        editor.querySelectorAll('[data-product-block-add]').forEach((button) => {
            button.disabled = blocks.length >= 6;
            if (button.classList.contains('product-block-add')) {
                button.textContent = blocks.length >= 6 ? 'Добавлено максимум 6 блоков' : 'Добавить товарный блок';
            }
        });
    };

    const updateTemplate = previewChanged;
    const updateColor = previewChanged;
    const updateGlobalStyle = previewChanged;
    const updateLogo = previewChanged;
    const logoEditor = editor.querySelector('[data-logo-editor]');
    if (logoEditor) {
        const input = logoEditor.querySelector('[name=logo_image_id]'), preview = logoEditor.querySelector('[data-logo-preview]'), symbol = logoEditor.querySelector('[data-logo-symbol]'), empty = logoEditor.querySelector('[data-logo-empty]'), file = logoEditor.querySelector('[data-logo-file]'), status = logoEditor.querySelector('[data-logo-status]'), remove = logoEditor.querySelector('[data-logo-remove]');
        let busy = false, disposed = false;
        editor.addEventListener('appearance:dispose', () => { disposed = true; });
        const apply = item => {
            if (disposed || !input.isConnected) return;
            input.value = item?.id || ''; const thematic = ['system-logo:flowers','system-logo:gifts'].includes(input.value); preview.hidden = !item || thematic; symbol.hidden = !thematic; symbol.style.color = editor.querySelector('[name=primary_color]').value;symbol.style.setProperty('--store-logo-mask',"url('/assets/system-media/logos/"+(input.value==='system-logo:gifts'?'gifts':'flowers')+"/logo.svg')"); empty.hidden = !!item; remove.hidden = !item;
            if (item) preview.src = item.url; else preview.removeAttribute('src');
            input.dispatchEvent(new Event('change', {bubbles:true}));
        };
        editor.querySelector('[name=primary_color]').addEventListener('input', event => { symbol.style.color = event.target.value; });
        logoEditor.querySelector('[data-logo-pick]').addEventListener('click', async () => {
            if (busy || disposed) return;
            const item = await window.ShopsBoxEditor.mediaPicker?.pick(input.value, {excludeSystem:true}); if (item) apply(item);
        });
        logoEditor.querySelector('[data-logo-upload]').addEventListener('click', () => { if (!busy && !disposed) file.click(); });
        remove.addEventListener('click', () => { if (!busy && !disposed) { apply(null); status.hidden = true; } });
        file.addEventListener('change', async () => {
            if (busy || disposed || !file.files[0]) return;
            busy = true; status.hidden = false; status.textContent = 'Загрузка...';
            const controls = [...logoEditor.querySelectorAll('button'), ...editor.querySelectorAll('button[name=appearance_action]')].map(button => [button,button.disabled]); controls.forEach(([button]) => button.disabled = true);
            try {
                if (!window.ShopsBoxEditor.mediaPicker?.upload) throw new Error('Обновите страницу редактора.');
                const item = await window.ShopsBoxEditor.mediaPicker.upload(file.files[0]);
                apply(item); if (!disposed) status.textContent = 'Логотип загружен.';
            } catch (error) { if (!disposed) status.textContent = error.message || 'Не удалось загрузить логотип.'; }
            finally { busy = false; file.value = ''; controls.forEach(([button,disabled]) => button.disabled = disabled); }
        });
        editor.querySelector('form.appearance-layout').addEventListener('submit', event => { if (busy) { event.preventDefault(); event.stopImmediatePropagation(); } }, true);
    }
    const updateRichPreviews = previewChanged;

    const updateSections = () => {
        const hero = sectionControl('hero');
        if (hero) {
            const enabled = hero.querySelector('input[type="checkbox"]');
            enabled.disabled = !heroOptional();
            if (!heroOptional()) enabled.checked = true;
            const requiredInput = hero.querySelector('[data-hero-required-input], input[type="hidden"][value="hero"]');
            if (requiredInput) requiredInput.disabled = heroOptional();
            const label = heroOptional() ? 'Баннер' : 'Главный блок (не удаляемый)';
            hero.querySelector('[data-section-label]').textContent = label;
            const addLabel = blockLibrary.querySelector('[data-preview-add="hero"] strong');
            if (addLabel) addLabel.textContent = label;
        }
        if (hero && heroFixed()) sectionOptions.prepend(hero);
        const controls = [...sectionOptions.querySelectorAll('[data-section-control]')];
        controls.forEach((control, index) => {
            const isHero = control.dataset.sectionControl === 'hero';
            const position = control.querySelector('.section-position');
            position.replaceChildren(...controls.map((item, optionIndex) => new Option(String(optionIndex + 1), String(optionIndex + 1))));
            position.value = String(index + 1);
            const fixed = isHero && heroFixed();
            position.disabled = fixed;
            control.querySelector('.section-drag-handle').draggable = !fixed;
            control.querySelector('[data-section-up]').disabled = fixed || index <= (heroFixed() ? 1 : 0);
            control.querySelector('[data-section-down]').disabled = fixed || index === controls.length - 1;
        });
        const addButtons = [...blockLibrary.querySelectorAll('[data-preview-add]')];
        addButtons.forEach((button) => {
            button.hidden = (button.dataset.previewAdd === 'hero' && !heroOptional()) || sectionEnabled(sectionControl(button.dataset.previewAdd));
        });
        blockLibrary.querySelector('[data-preview-library-empty]').hidden = addButtons.some((button) => !button.hidden) || productBlocks().length < 6;
        previewChanged();
    };

    editor.addEventListener('appearance:sections-changed', updateSections);

    const moveEnabledSection = (control, direction) => {
        const enabled = [...sectionOptions.querySelectorAll('[data-section-control]')].filter(sectionEnabled);
        const index = enabled.indexOf(control);
        const target = enabled[index + direction];
        if (!target || (heroFixed() && (control.dataset.sectionControl === 'hero' || target.dataset.sectionControl === 'hero'))) return;
        if (direction < 0) sectionOptions.insertBefore(control, target);
        else sectionOptions.insertBefore(target, control);
        updateSections();
    };

    editor.addEventListener('input', (event) => {
        const slide = event.target.closest('[data-hero-slide]');
        if (slide) {
            activeSlide = slide;
            slide.classList.add('is-active');
            slideElements().filter((item) => item !== slide).forEach((item) => item.classList.remove('is-active'));
            slide.querySelector('[data-slide-summary]').textContent = field(slide, 'title').value.trim() || 'Без заголовка';
            updateHeroPreview();
        }
        const productBlock = event.target.closest('[data-product-block]');
        if (productBlock && event.target.matches('[data-product-title]')) updateProductBlock(productBlock);
        if (event.target.matches('[name^="faqs"][name$="[question]"], [name^="faqs"][name$="[answer]"]') && event.target.value.trim() !== '') {
            const faqControl = sectionControl('faq');
            faqControl.querySelector('input[type="checkbox"]').checked = true;
            updateSections();
        }
        if (event.target.closest('[data-config-section="benefits"], [data-config-section="content"], [data-config-section="reviews"], [data-config-section="faq"]')) updateRichPreviews();
    });

    editor.addEventListener('change', (event) => {
        if (event.target.matches('[data-collection-mode]')) {
            event.target.closest('[data-collection-settings]').querySelector('[data-collection-slider-settings]').hidden = event.target.value !== 'carousel';
        }
        const slide = event.target.closest('[data-hero-slide]');
        if (slide) {
            if (event.target.matches('[data-slide-field="image_id"]')) updateSlideImage(slide);
            updateHeroPreview();
        }
        const productBlock = event.target.closest('[data-product-block]');
        if (productBlock) {
            if (event.target.matches('[data-product-source]')) updateProductSource(productBlock);
            if (event.target.matches('[data-product-columns], [data-product-layout]')) updateProductBlock(productBlock);
        }
        if (event.target.closest('[data-config-section="benefits"]')) {
            const setting = event.target.closest('.benefit-setting');
            if (event.target.matches('[data-benefit-color]')) {
                setting.querySelector('[data-media-preview]').style.setProperty('--media-color', event.target.value);
            }
            updateRichPreviews();
        }
        if (event.target.matches('[data-review-shape]')) {
            const avatar = event.target.closest('.review-editor-meta').querySelector('[data-media-preview]');
            avatar.classList.remove('shape-circle', 'shape-rounded', 'shape-square');
            avatar.classList.add(`shape-${event.target.value}`);
        }
        if (event.target.closest('[data-config-section="content"], [data-config-section="reviews"], [data-config-section="faq"]')) updateRichPreviews();
    });

    const setPanelExpanded = (panel, expanded) => {
        const legend = panel.querySelector(':scope > legend');
        panel.classList.toggle('is-collapsed', !expanded);
        legend.setAttribute('aria-expanded', String(expanded));
    };

    const switchEditorPanel = (name) => {
        editorTabs.forEach((button) => {
            const active = button.dataset.editorTab === name;
            button.classList.toggle('is-active', active);
            button.setAttribute('aria-pressed', String(active));
        });
        editor.querySelectorAll('[data-editor-panel]').forEach((panel) => {
            panel.hidden = panel.dataset.editorPanel !== name;
        });
    };

    const initializeCollapsiblePanel = (panel, expanded) => {
        if (panel.dataset.collapsibleReady === '1') return;
        const legend = panel.querySelector(':scope > legend');
        if (!legend) return;
        panel.dataset.collapsibleReady = '1';
        panel.classList.add('is-collapsible');
        legend.setAttribute('role', 'button');
        legend.setAttribute('tabindex', '0');
        setPanelExpanded(panel, expanded);
        const toggle = () => setPanelExpanded(panel, panel.classList.contains('is-collapsed'));
        legend.addEventListener('click', toggle);
        legend.addEventListener('keydown', (event) => {
            if (event.key !== 'Enter' && event.key !== ' ') return;
            event.preventDefault();
            toggle();
        });
    };

    const initializedPanels = new Set();
    editor.addEventListener('appearance:register-panel', (event) => {
        const panel = event.detail?.panel;
        if (panel && editor.contains(panel)) initializeCollapsiblePanel(panel, false);
    });
    editor.querySelectorAll('.appearance-group').forEach((panel) => {
        const panelName = panel.dataset.editorPanel || 'layout';
        initializeCollapsiblePanel(panel, !initializedPanels.has(panelName));
        initializedPanels.add(panelName);
    });

    editorTabs.forEach((button) => {
        button.addEventListener('click', () => switchEditorPanel(button.dataset.editorTab));
    });

    editor.querySelectorAll('[data-block-library-open]').forEach((button) => {
        button.addEventListener('click', () => {
            blockDialog.showModal();
        });
    });
    editor.querySelector('[data-block-library-close]').addEventListener('click', () => blockDialog.close());
    blockDialog.addEventListener('click', (event) => {
        if (event.target === blockDialog) blockDialog.close();
    });
    editor.querySelectorAll('[data-library-tab]').forEach((button) => {
        button.addEventListener('click', () => {
            editor.querySelectorAll('[data-library-tab]').forEach((item) => {
                const active = item === button;
                item.classList.toggle('is-active', active);
                item.setAttribute('aria-pressed', String(active));
            });
            editor.querySelectorAll('[data-library-panel]').forEach((panel) => {
                panel.hidden = panel.dataset.libraryPanel !== button.dataset.libraryTab;
            });
        });
    });

    editor.querySelectorAll('[data-layout-preset]').forEach((button) => {
        button.addEventListener('click', () => {
            const orderedNames = button.dataset.layoutPreset.split(',');
            const controls = [...sectionOptions.querySelectorAll('[data-section-control]')];
            controls.forEach((control) => {
                control.querySelector('input[type="checkbox"]').checked = orderedNames.includes(control.dataset.sectionControl);
            });
            orderedNames.forEach((name) => {
                const control = sectionControl(name);
                if (control) sectionOptions.appendChild(control);
            });
            controls.filter((control) => !orderedNames.includes(control.dataset.sectionControl))
                .forEach((control) => sectionOptions.appendChild(control));
            const hero = sectionControl('hero');
            if (hero && heroFixed()) sectionOptions.prepend(hero);
            updateSections();
            blockDialog.close();
            previewStage.scrollTo({ top: 0, behavior: 'smooth' });
        });
    });

    editor.querySelectorAll('[data-media-picker-open]').forEach((button) => {
        button.addEventListener('click', async () => {
            mediaPickerTarget = button.closest('.benefit-setting, .editor-item');
            const kind = button.dataset.mediaKind;
            const target = mediaPickerTarget, input = target.querySelector('[data-media-value]');
            const extras = [...mediaPickerDialog.querySelectorAll(`[data-media-picker-group="${kind}"] [data-media-option]`)].map(option => ({ id: option.dataset.mediaValue, url: option.dataset.mediaUrl, label: option.textContent.trim(), source: 'shared', system: option.dataset.mediaSystem === '1' }));
            const item = await window.ShopsBoxEditor.mediaPicker.pick(input.value.replace(/^media:/, ''), { extras });
            if (!item || !target.isConnected) return;
            const imageWrap = target.querySelector('[data-media-preview]');
            input.value = item.id.startsWith('system-benefit:') || item.id.startsWith('system-review:') ? item.id : 'media:' + item.id;
            imageWrap.querySelector('img').src = item.url;
            imageWrap.classList.toggle('is-system', item.system === true);
            imageWrap.style.setProperty('--media-url', `url("${item.url.replaceAll('"', '%22')}")`);
            updateRichPreviews();
        });
    });
    mediaPickerDialog.querySelector('[data-media-picker-close]').addEventListener('click', () => mediaPickerDialog.close());
    mediaPickerDialog.addEventListener('click', (event) => {
        if (event.target === mediaPickerDialog) mediaPickerDialog.close();
        const option = event.target.closest('[data-media-option]');
        if (!option || !mediaPickerTarget) return;
        const input = mediaPickerTarget.querySelector('[data-media-value]');
        const imageWrap = mediaPickerTarget.querySelector('[data-media-preview]');
        const image = imageWrap.querySelector('img');
        input.value = option.dataset.mediaValue;
        image.src = option.dataset.mediaUrl;
        imageWrap.classList.toggle('is-system', option.dataset.mediaSystem === '1');
        imageWrap.style.setProperty('--media-url', `url("${option.dataset.mediaUrl.replaceAll('"', '%22')}")`);
        mediaPickerDialog.close();
        updateRichPreviews();
    });

    const selectPreviewDevice = device => {
        if (!['desktop', 'tablet', 'mobile'].includes(device)) return;
        previewStage.dataset.previewDevice = device;
        editor.querySelectorAll('button[data-preview-device]').forEach((item) => {
            const active = item.dataset.previewDevice === device;
            item.classList.toggle('is-active', active);
            item.setAttribute('aria-pressed', String(active));
        });
    };
    editor.querySelectorAll('button[data-preview-device]').forEach((button) => {
        button.addEventListener('click', () => selectPreviewDevice(button.dataset.previewDevice));
    });
    editor.addEventListener('appearance:preview-device', event => selectPreviewDevice(event.detail.device));

    editor.addEventListener('click', (event) => {
        const addProductBlock = event.target.closest('[data-product-block-add]');
        if (addProductBlock) {
            if (productBlocks().length >= 6) return;
            const id = `products-${Date.now().toString(36)}`;
            const editorHolder = document.createElement('template');
            editorHolder.innerHTML = productBlockTemplate.innerHTML.replaceAll('__ID__', id).trim();
            const block = editorHolder.content.firstElementChild;
            productBlockEditors.appendChild(block);
            createProductSectionControl(id, 'Новая подборка');
            initializeCollapsiblePanel(block, true);
            renumberProductBlocks();
            updateSections();
            if (blockDialog.open) blockDialog.close();
            block.scrollIntoView({ behavior: 'smooth', block: 'start' });
            return;
        }
        const removeProductBlock = event.target.closest('[data-product-block-remove]');
        if (removeProductBlock) {
            if (productBlocks().length <= 1) return;
            const block = removeProductBlock.closest('[data-product-block]');
            const id = block.dataset.productBlockId;
            sectionControl(`product:${id}`)?.remove();
            block.remove();
            renumberProductBlocks();
            updateSections();
            return;
        }
        const slideSelect = event.target.closest('[data-slide-select]');
        if (slideSelect) {
            const slide = slideSelect.closest('[data-hero-slide]');
            const shouldExpand = slide.querySelector('[data-slide-body]').hidden || slide !== activeSlide;
            selectSlide(slide, shouldExpand);
            if (!shouldExpand) setSlideExpanded(slide, false);
            return;
        }
        const previewAction = event.target.closest('[data-preview-up], [data-preview-down], [data-preview-edit], [data-preview-hide], [data-preview-add]');
        if (previewAction) {
            const name = previewAction.dataset.previewAdd || previewAction.closest('[data-preview-section]')?.dataset.previewSection;
            const control = sectionControl(name);
            if (previewAction.matches('[data-preview-add]')) {
                control.querySelector('input[type="checkbox"]').checked = true;
                updateSections();
                blockDialog.close();
            } else if (previewAction.matches('[data-preview-hide]')) {
                if (name === 'hero' && !heroOptional()) return;
                control.querySelector('input[type="checkbox"]').checked = false;
                updateSections();
            } else if (previewAction.matches('[data-preview-up]')) {
                moveEnabledSection(control, -1);
            } else if (previewAction.matches('[data-preview-down]')) {
                moveEnabledSection(control, 1);
            } else if (previewAction.matches('[data-preview-edit]')) {
                const config = editor.querySelector(`[data-config-section="${name}"]`);
                if (config) {
                    switchEditorPanel(config.dataset.editorPanel || 'layout');
                    setPanelExpanded(config, true);
                    config.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
                else if (name === 'contacts') window.location.assign(editor.dataset.storeSettingsUrl);
            }
            return;
        }
        const sectionAction = event.target.closest('[data-section-up], [data-section-down]');
        if (sectionAction) {
            const control = sectionAction.closest('[data-section-control]');
            if (heroFixed() && control.dataset.sectionControl === 'hero') return;
            if (sectionAction.matches('[data-section-up]') && control.previousElementSibling && (!heroFixed() || control.previousElementSibling.dataset.sectionControl !== 'hero')) {
                sectionOptions.insertBefore(control, control.previousElementSibling);
            } else if (sectionAction.matches('[data-section-down]') && control.nextElementSibling) {
                sectionOptions.insertBefore(control.nextElementSibling, control);
            }
            updateSections();
            return;
        }
        const action = event.target.closest('[data-slide-up], [data-slide-down], [data-slide-remove]');
        if (!action) return;
        const slide = action.closest('[data-hero-slide]');
        if (action.matches('[data-slide-up]') && slide.previousElementSibling) {
            slides.insertBefore(slide, slide.previousElementSibling);
        } else if (action.matches('[data-slide-down]') && slide.nextElementSibling) {
            slides.insertBefore(slide.nextElementSibling, slide);
        } else if (action.matches('[data-slide-remove]') && slideElements().length > 1) {
            const replacement = slide.nextElementSibling || slide.previousElementSibling;
            slide.remove();
            if (activeSlide === slide) activeSlide = replacement;
        }
        renumberSlides();
    });

    addSlide.addEventListener('click', () => {
        if (slideElements().length >= 5) return;
        const slide = slideTemplate.content.firstElementChild.cloneNode(true);
        slides.appendChild(slide);
        updateSlideImage(slide);
        selectSlide(slide, true);
        renumberSlides();
        slide.scrollIntoView({ behavior: 'smooth', block: 'center' });
    });

    editor.querySelectorAll('[name="template"]').forEach((input) => input.addEventListener('change', updateTemplate));
    editor.querySelector('[name="home_layout"]')?.addEventListener('change', () => editor.dispatchEvent(new Event('appearance:sections-changed')));
    editor.querySelector('[name="hero_presentation"]')?.addEventListener('change', previewChanged);
    editor.querySelectorAll('[name="primary_color"]').forEach((input) => input.addEventListener('change', updateColor));
    editor.querySelectorAll('[data-global-style]').forEach((input) => input.addEventListener('change', updateGlobalStyle));
    editor.querySelectorAll('[name="logo_image_id"]').forEach((input) => input.addEventListener('change', updateLogo));
    showStoreNameWithLogo?.addEventListener('change', updateLogo);
    sectionOptions.addEventListener('change', (event) => {
        if (event.target.matches('.section-position')) {
            const control = event.target.closest('[data-section-control]');
            if (!heroFixed() || control.dataset.sectionControl !== 'hero') {
                const controls = [...sectionOptions.querySelectorAll('[data-section-control]')];
                const index = Math.max(heroFixed() ? 1 : 0, Number(event.target.value) - 1);
                const target = controls[index];
                if (target && target !== control) sectionOptions.insertBefore(control, index < controls.indexOf(control) ? target : target.nextElementSibling);
            }
        }
        if (event.target.matches('[data-section-control] input[type="checkbox"], .section-position')) updateSections();
    });
    editor.querySelectorAll('[data-category-image-select]').forEach((select) => {
        select.addEventListener('change', () => {
            const thumb = select.closest('.category-image-setting').querySelector('[data-category-image-thumb]');
            const imageUrl = select.selectedOptions[0]?.dataset.imageUrl || '';
            thumb.hidden = imageUrl === '';
            if (imageUrl !== '') thumb.querySelector('img').src = imageUrl;
        });
    });
    const contentImageSelect = editor.querySelector('[data-content-image-select]');
    contentImageSelect?.addEventListener('change', () => {
        const thumb = editor.querySelector('[data-content-image-thumb]');
        const imageUrl = contentImageSelect.selectedOptions[0]?.dataset.imageUrl || '';
        thumb.hidden = imageUrl === '';
        if (imageUrl !== '') thumb.querySelector('img').src = imageUrl;
    });

    const orderedControls = [...sectionOptions.querySelectorAll('[data-section-control]')]
        .sort((left, right) => Number(left.querySelector('.section-position').value) - Number(right.querySelector('.section-position').value));
    orderedControls.forEach((control) => sectionOptions.appendChild(control));
    const heroControl = sectionOptions.querySelector('[data-section-control="hero"]');
    if (heroControl && heroFixed()) sectionOptions.prepend(heroControl);

    slides.addEventListener('dragstart', (event) => {
        if (!event.target.matches('.appearance-slide-handle')) return;
        const slide = event.target.closest('[data-hero-slide]');
        slide.classList.add('is-dragging');
        activeSlide = slide;
    });
    slides.addEventListener('dragover', (event) => {
        const dragging = slides.querySelector('.is-dragging');
        if (!dragging) return;
        event.preventDefault();
        const target = event.target.closest('[data-hero-slide]');
        if (!target || target === dragging) return;
        const bounds = target.getBoundingClientRect();
        slides.insertBefore(dragging, event.clientY < bounds.top + bounds.height / 2 ? target : target.nextElementSibling);
    });
    slides.addEventListener('dragend', () => {
        slides.querySelector('.is-dragging')?.classList.remove('is-dragging');
        renumberSlides();
    });

    sectionOptions.addEventListener('dragstart', (event) => {
        if (!event.target.matches('.section-drag-handle')) return;
        if (heroFixed() && event.target.closest('[data-section-control]').dataset.sectionControl === 'hero') { event.preventDefault(); return; }
        event.target.closest('[data-section-control]').classList.add('is-dragging');
    });
    sectionOptions.addEventListener('dragend', () => {
        sectionOptions.querySelector('.is-dragging')?.classList.remove('is-dragging');
        updateSections();
    });
    sectionOptions.addEventListener('dragover', (event) => {
        const dragging = sectionOptions.querySelector('.is-dragging');
        if (!dragging) return;
        event.preventDefault();
        const target = event.target.closest('[data-section-control]');
        if (!target || target === dragging) return;
        if (heroFixed() && target.dataset.sectionControl === 'hero') {
            sectionOptions.insertBefore(dragging, heroControl.nextElementSibling);
            return;
        }
        const bounds = target.getBoundingClientRect();
        sectionOptions.insertBefore(dragging, event.clientY < bounds.top + bounds.height / 2 ? target : target.nextElementSibling);
    });

    slideElements().forEach((slide, index) => {
        updateSlideImage(slide);
        setSlideExpanded(slide, index === 0);
    });
    activeSlide = slideElements()[0] || null;
    renumberSlides();
    renumberProductBlocks();
    updateTemplate();
    updateColor();
    updateGlobalStyle();
    updateLogo();
    updateRichPreviews();
    updateSections();
    switchEditorPanel('layout');
    };
    window.ShopsBoxEditor = window.ShopsBoxEditor || {};
    window.ShopsBoxEditor.controls = initialize;
    initialize();
})();
