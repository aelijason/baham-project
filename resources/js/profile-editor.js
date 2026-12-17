import { enhanceProfileChoices } from './profile-choices';

const editor = document.querySelector('[data-profile-editor]');
if (editor) {
    const permissionDeclaration = editor.querySelector('[data-permission-declaration]');
    if (permissionDeclaration) {
        const relationship = permissionDeclaration.closest('form')?.querySelector('[name="profile_created_for"]');
        const copy = permissionDeclaration.querySelector('[data-permission-copy]');
        const subjects = JSON.parse(permissionDeclaration.dataset.permissionSubjects || '{}');
        const updatePermissionCopy = () => {
            if (relationship && copy) copy.textContent = copy.dataset.template.replace(':subject', subjects[relationship.value] || subjects.relative || 'this relative');
        };
        relationship?.addEventListener('change', () => {
            const declaration = permissionDeclaration.querySelector('[name="permission_declaration"]');
            if (declaration) declaration.checked = false;
            const candidatePermission = permissionDeclaration.closest('form')?.querySelector('[name="candidate_permission"]');
            if (candidatePermission) candidatePermission.checked = false;
            updatePermissionCopy();
        });
        updatePermissionCopy();
    }
    const panels = [...editor.querySelectorAll('[data-profile-panel]')];
    const steps = [...editor.querySelectorAll('[data-profile-step]')];
    const groupTabs = [...editor.querySelectorAll('[data-profile-group-tab]')];
    const sectionNavs = [...editor.querySelectorAll('[data-profile-section-nav]')];
    const statusGroups = [...editor.querySelectorAll('[data-profile-status-group]')];
    const anchorMap = { display_name:['basic','display_name'], gender:['basic','gender'], marital_status:['basic','marital_status'], bio:['basic','bio'], country:['location','country'], city:['location','city'], education:['career','education'], occupation:['career','occupation'], languages:['culture','mother_tongue'] };
    const show = () => {
        let hash = location.hash.slice(1);
        try { hash=decodeURIComponent(hash); } catch {}
        const mapped = anchorMap[hash];
        const key = mapped?.[0] ?? (hash.startsWith('profile-section-') ? hash.slice(16) : 'basic');
        const current = panels.some(panel => panel.dataset.profilePanel === key) ? key : 'basic';
        panels.forEach(panel => { panel.hidden = panel.dataset.profilePanel !== current; });
        const group = panels.find(panel => panel.dataset.profilePanel === current)?.dataset.profileGroup ?? 'profile';
        groupTabs.forEach(tab => { if (tab.dataset.profileGroupTab === group) tab.setAttribute('aria-current','page'); else tab.removeAttribute('aria-current'); });
        sectionNavs.forEach(nav => { nav.hidden = nav.dataset.profileSectionNav !== group; });
        statusGroups.forEach(details => { details.open = details.dataset.profileStatusGroup === group; });
        steps.forEach(step => { if (step.dataset.profileStep === current) step.setAttribute('aria-current','step'); else step.removeAttribute('aria-current'); });
        editor.querySelectorAll('[data-profile-sidebar-step]').forEach(link=>{if(link.dataset.profileSidebarStep===current)link.setAttribute('aria-current','step');else link.removeAttribute('aria-current');});
        editor.querySelectorAll('[data-section-tip]').forEach(tips=>{tips.hidden=tips.dataset.sectionTip!==current;});
        steps.find(step=>step.dataset.profileStep===current)?.scrollIntoView({block:'nearest',inline:'center'});
        if (mapped) {
            const target=mapped[1] ? editor.querySelector(`#pf-${current}-${mapped[1]}`) : panels.find(panel=>!panel.hidden);
            target?.focus({preventScroll:true}); target?.scrollIntoView({block:'center'});
        }
        if (hash && !mapped) panels.find(panel => !panel.hidden)?.scrollIntoView({block:'start'});
    };
    const firstError = [...editor.querySelectorAll('.field-error')].find(node => node.textContent.trim());
    if (firstError) history.replaceState(null,'',`#profile-section-${firstError.closest('[data-profile-panel]').dataset.profilePanel}`);
    show(); window.addEventListener('hashchange',show);
    groupTabs.forEach(tab => tab.addEventListener('keydown', event => {
        const index = groupTabs.indexOf(tab);
        if (!['ArrowLeft','ArrowRight','Home','End'].includes(event.key)) return;
        event.preventDefault();
        const direction = document.documentElement.dir === 'rtl' ? -1 : 1;
        const next = event.key === 'Home' ? 0 : event.key === 'End' ? groupTabs.length - 1 : (index + (event.key === 'ArrowRight' ? direction : -direction) + groupTabs.length) % groupTabs.length;
        groupTabs[next].focus(); groupTabs[next].click();
    }));
    const identityChoices = [...editor.querySelectorAll('[data-identity-choice]')];
    if (identityChoices.length) {
        const identityChoice = () => {
            const selected = editor.querySelector('[data-identity-choice]:checked')?.value;
            if (!selected) return;
            editor.querySelectorAll('[data-identity-method]').forEach(wrapper => {
                wrapper.hidden = wrapper.dataset.identityMethod !== selected;
            });
        };
        identityChoices.forEach(input => input.addEventListener('change', identityChoice));
        identityChoice();
    }
    steps.forEach(step => step.addEventListener('keydown',event => {
        const visibleSteps = steps.filter(candidate => !candidate.closest('[data-profile-section-nav]')?.hidden);
        const index = visibleSteps.indexOf(step);
        if (['ArrowLeft','ArrowRight','Home','End'].includes(event.key)) {
            event.preventDefault();
            const direction = document.documentElement.dir === 'rtl' ? -1 : 1;
            const next = event.key==='Home' ? 0 : event.key==='End' ? visibleSteps.length-1 : (index+(event.key==='ArrowRight'?direction:-direction)+visibleSteps.length)%visibleSteps.length;
            visibleSteps[next].focus(); visibleSteps[next].click();
        }
    }));
    const country = document.getElementById('pf-location-country');
    const state = document.getElementById('pf-location-state');
    const city = document.getElementById('pf-location-city');
    const otherCity = editor.querySelector('[data-other-city]');
    const otherCityInput = otherCity.querySelector('input');
    const chooseCityLabel = city.options[0].textContent;
    const otherCityLabel = city.querySelector('[value="__other__"]').textContent;
    const syncOtherCity = () => {
        const manual = city.value === '__other__';
        otherCity.hidden = !manual;
        otherCityInput.disabled = !manual;
        otherCityInput.required = manual;
    };
    city.addEventListener('change', syncOtherCity);syncOtherCity();
    const cityCache=new Map();
    const normalizeRegion=value=>value.normalize('NFD').replace(/[\u0300-\u036f]/g,'').replace(/[^a-z0-9]/gi,'').toLowerCase();
    let cityRequest = 0;
    const currentCities=async (preserve = false) => {
        const request = ++cityRequest, selected = preserve ? city.value : '', code = country.value, region = state.value;
        city.disabled=false;
        city.replaceChildren(new Option(chooseCityLabel,''),new Option(otherCityLabel,'__other__'));
        if (selected && selected !== '__other__') city.add(new Option(selected,selected),1);
        city.value=selected;
        syncOtherCity();
        if(!/^[A-Z]{2}$/.test(code))return;
        city.setAttribute('aria-busy','true');
        city.disabled=true;
        try {
            if(!cityCache.has(code))cityCache.set(code,fetch(`${editor.dataset.citiesUrl}/${code}.json`,{credentials:'same-origin'}).then(response=>{if(!response.ok)throw new Error('No suggestions');return response.json();}));
            const data=await cityCache.get(code);if(request!==cityRequest)return;
            const names=region ? data.regions[normalizeRegion(region)] ?? data.all : data.all;
            city.replaceChildren(new Option(chooseCityLabel,''),...names.map(name=>new Option(name,name)),new Option(otherCityLabel,'__other__'));
            if(selected && selected!=='__other__' && !names.includes(selected))city.add(new Option(selected,selected),1);
            city.value=selected;
        }catch {cityCache.delete(code);} // Other city remains available if the local list cannot load.
        finally {if(request===cityRequest){city.disabled=false;city.removeAttribute('aria-busy');syncOtherCity();}}
    };
    state.addEventListener('change',()=>{otherCityInput.value='';currentCities();});
    currentCities(true);
    let geography;
    country.addEventListener('change', async () => {
        const selectedCountry = country.value;
        state.replaceChildren(new Option(state.options[0]?.textContent ?? 'Choose an option',''));
        otherCityInput.value='';currentCities();
        try {
            geography ??= fetch(editor.dataset.geographyUrl,{credentials:'same-origin'}).then(response => {if(!response.ok) throw new Error('Unavailable'); return response.json();});
            const data = await geography;
            if (country.value!==selectedCountry) return;
            const item = data.find(item=>item.countryShortCode===selectedCountry);
            state.append(...(item?.regions ?? []).map(region=>new Option(region.name,region.name)));
            state.setCustomValidity('');
        } catch { geography=undefined; state.setCustomValidity('Location options could not load. Reload the page and try again.'); state.reportValidity(); }
    });
    editor.querySelectorAll('[data-profile-section-form]').forEach(form => {
        const conditions = () => form.querySelectorAll('[data-field-condition],[data-field-condition-any]').forEach(wrapper => {
            const single = wrapper.dataset.fieldCondition;
            const control = form.elements[single ?? wrapper.dataset.fieldConditionAny];
            const visible = single
                ? control?.value === wrapper.dataset.fieldConditionValue
                : (wrapper.dataset.fieldConditionValues ?? '').split('|').includes(control?.value);
            wrapper.hidden = !visible;
            wrapper.querySelectorAll('input,select,textarea').forEach(input=>{input.disabled=!visible || !!(input.closest('[data-choice-fallback]') && wrapper.querySelector('.profile-choice'));});
        });
        form.addEventListener('change',conditions); conditions();
        form.addEventListener('input',()=>{ form.dataset.dirty='true'; });
        form.addEventListener('change',()=>{ form.dataset.dirty='true'; });
        form.querySelectorAll('select[multiple]').forEach(select=>{
            let previous = new Set([...select.selectedOptions].map(option=>option.value));
            select.addEventListener('change',()=>{
                const values=[...select.selectedOptions].map(option=>option.value);
                const addedAny=values.includes('any')&&!previous.has('any');
                if (values.includes('any')&&values.length>1) [...select.options].forEach(option=>{if(addedAny)option.selected=option.value==='any';else if(option.value==='any')option.selected=false;});
                previous=new Set([...select.selectedOptions].map(option=>option.value));
            });
        });
    });
    editor.addEventListener('submit', event => {
        const form=event.target;
        const others=[...editor.querySelectorAll('[data-profile-section-form]')].some(other=>other!==form&&other.dataset.dirty==='true');
        if(others&&!confirm('Another section has unsaved changes. Continue and leave those changes?')) {event.preventDefault();return;}
        editor.querySelectorAll('[data-profile-section-form]').forEach(section=>{section.dataset.dirty='false';});
    });
    window.addEventListener('beforeunload',event=>{ if([...editor.querySelectorAll('[data-profile-section-form]')].some(form=>form.dataset.dirty==='true')) {event.preventDefault();event.returnValue='';} });
    const date=document.getElementById('pf-basic-birth_date'), age=document.getElementById('pf-basic-age');
    if (date && age) date.addEventListener('input',()=>{
        if(!/^\d{4}-\d{2}-\d{2}$/.test(date.value)) {age.value='';return;}
        const [year,month,day]=date.value.split('-').map(Number);
        const today=Object.fromEntries(new Intl.DateTimeFormat('en',{timeZone:'Asia/Karachi',year:'numeric',month:'numeric',day:'numeric'}).formatToParts(new Date()).filter(part=>['year','month','day'].includes(part.type)).map(part=>[part.type,Number(part.value)]));
        let years=today.year-year;
        if(today.month<month||(today.month===month&&today.day<day))years--;
        age.value=years>=0?String(years):'';
    });
    const same=document.getElementById('pf-contact-same_mobile'), mobile=document.getElementById('pf-contact-contact_phone'), whatsapp=document.getElementById('pf-contact-whatsapp');
    const sync=()=>{if(same.checked)whatsapp.value=mobile.value;whatsapp.readOnly=same.checked;};
    if (same && mobile && whatsapp) { same.addEventListener('change',sync);mobile.addEventListener('input',sync);sync(); }
    const password=document.getElementById('profile-new-password'), strength=editor.querySelector('[data-password-strength]');
    if (password && strength) password.addEventListener('input',()=>{const size=new TextEncoder().encode(password.value).length;strength.textContent=!password.value?'':password.value.length<12?'Use at least 12 characters.':size>72?'Use no more than 72 UTF-8 bytes.':'Length requirement met. A unique password or passphrase is recommended.';});

    const files=editor.querySelector('[data-photo-files]'), crop=editor.querySelector('[data-photo-crop]');
    if(files&&crop){
        const replacement=editor.querySelector('[data-replace-photo-id]');
        const targetSlot=editor.querySelector('[data-photo-target-slot]');
        const clientError=editor.querySelector('[data-photo-client-error]');
        const canvas=crop.querySelector('canvas'), ctx=canvas.getContext('2d');
        const size=crop.querySelector('[data-crop-size]'), x=crop.querySelector('[data-crop-x]'), y=crop.querySelector('[data-crop-y]');
        const cropStatus=crop.querySelector('[data-crop-status]');
        let image, activeSlot, previewUrl, pickerSnapshot;
        const slotFor=number=>editor.querySelector(`[data-gallery-slot="${number}"]`);
        const clearError=()=>{if(clientError){clientError.textContent='';clientError.hidden=true;}};
        const showError=key=>{if(clientError){clientError.textContent=clientError.dataset[key]||key;clientError.hidden=false;}};
        const closeCrop=()=>{if(crop.open&&typeof crop.close==='function')crop.close();else crop.removeAttribute('open');};
        const openCrop=()=>{
            if(crop.open)return;
            if(typeof crop.showModal==='function')crop.showModal();
            else crop.setAttribute('open','');
        };
        const clearSlotPreview=slot=>{
            if(!slot)return;
            slot.classList.remove('has-local-selection');
            const preview=slot.querySelector('[data-selected-photo]');
            const state=slot.querySelector('[data-selection-status]');
            const actions=slot.querySelector('[data-photo-selection-actions]');
            if(preview){preview.hidden=true;preview.removeAttribute('src');}
            if(state)state.hidden=true;
            if(actions)actions.hidden=true;
        };
        const resetSelection=()=>{
            closeCrop();
            clearSlotPreview(activeSlot);
            if(previewUrl)URL.revokeObjectURL(previewUrl);
            previewUrl=undefined;image=undefined;activeSlot=undefined;
            files.value='';files.setCustomValidity('');replacement.value='';targetSlot.value='';pickerSnapshot=undefined;
            cropStatus.textContent='';clearError();
        };
        const draw=()=>{
            if(!image)return;
            const length=Math.min(image.naturalWidth,image.naturalHeight)*Number(size.value)/1000;
            ctx.fillStyle='#fff';ctx.fillRect(0,0,canvas.width,canvas.height);
            ctx.drawImage(image,(image.naturalWidth-length)*Number(x.value)/100,(image.naturalHeight-length)*Number(y.value)/100,length,length,0,0,canvas.width,canvas.height);
        };
        const openPicker=(slot, photoId='')=>{
            pickerSnapshot={slot:targetSlot.value,photo:replacement.value};
            targetSlot.value=String(slot);
            replacement.value=photoId;
        };
        editor.querySelectorAll('[data-photo-slot-trigger]').forEach(trigger=>{
            const choose=()=>openPicker(trigger.dataset.photoSlot);
            trigger.addEventListener('click',choose);
            trigger.addEventListener('keydown',event=>{
                if(event.key==='Enter'||event.key===' '){event.preventDefault();trigger.click();}
            });
        });
        editor.querySelectorAll('[data-replace-photo]').forEach(button=>button.addEventListener('click',()=>{
            openPicker(button.dataset.photoSlot,button.dataset.replacePhoto);
            files.click();
        }));
        files.addEventListener('cancel',()=>{
            if(pickerSnapshot){targetSlot.value=pickerSnapshot.slot;replacement.value=pickerSnapshot.photo;pickerSnapshot=undefined;}
        });
        files.addEventListener('change',()=>{
            clearError();
            const file=files.files[0];
            if(!file){if(pickerSnapshot){targetSlot.value=pickerSnapshot.slot;replacement.value=pickerSnapshot.photo;pickerSnapshot=undefined;}return;}
            if(files.files.length!==1||file.size>5*1024*1024||!['image/jpeg','image/png','image/webp'].includes(file.type)){
                resetSelection();showError('errorFile');return;
            }
            clearSlotPreview(activeSlot);
            if(previewUrl)URL.revokeObjectURL(previewUrl);
            activeSlot=slotFor(targetSlot.value);
            if(!activeSlot||!activeSlot.isConnected||targetSlot.value==='')activeSlot=editor.querySelector('.gallery-photo-slot.is-empty')||slotFor(0);
            targetSlot.value=activeSlot?.dataset.gallerySlot||'0';
            if(!activeSlot){resetSelection();showError('errorSlot');return;}
            activeSlot.classList.add('has-local-selection');
            const preview=activeSlot.querySelector('[data-selected-photo]');
            const state=activeSlot.querySelector('[data-selection-status]');
            const actions=activeSlot.querySelector('[data-photo-selection-actions]');
            previewUrl=URL.createObjectURL(file);preview.src=previewUrl;preview.hidden=false;state.hidden=false;actions.hidden=false;
            image=new Image();
            image.onload=()=>{
                if(image.naturalWidth*image.naturalHeight>16000000||Math.min(image.naturalWidth,image.naturalHeight)<100){resetSelection();showError('errorDimensions');return;}
                size.value='1000';x.value='50';y.value='50';draw();cropStatus.textContent='';
                openCrop();
            };
            image.onerror=()=>{resetSelection();showError('errorOpen');};
            image.src=previewUrl;pickerSnapshot=undefined;
        });
        [size,x,y].forEach(input=>input.addEventListener('input',draw));
        editor.querySelectorAll('[data-open-photo-crop]').forEach(button=>button.addEventListener('click',()=>{if(image){draw();openCrop();}}));
        crop.querySelectorAll('[data-close-photo-crop],[data-cancel-photo-crop]').forEach(button=>button.addEventListener('click',closeCrop));
        crop.addEventListener('click',event=>{if(event.target===crop)closeCrop();});
        crop.querySelector('[data-apply-crop]').addEventListener('click',()=>{
            if(!image)return;
            canvas.toBlob(blob=>{
                if(!blob){cropStatus.textContent=cropStatus.dataset.cropError;return;}
                const transfer=new DataTransfer();transfer.items.add(new File([blob],'profile-crop.jpg',{type:'image/jpeg'}));files.files=transfer.files;
                if(previewUrl)URL.revokeObjectURL(previewUrl);
                previewUrl=URL.createObjectURL(blob);activeSlot.querySelector('[data-selected-photo]').src=previewUrl;
                const selectionCopy=activeSlot.querySelector('[data-selection-copy]');
                selectionCopy.textContent=selectionCopy.dataset.croppedCopy;
                cropStatus.textContent=cropStatus.dataset.cropReady;closeCrop();
            },'image/jpeg',.9);
        });
        editor.querySelectorAll('[data-cancel-photo-selection]').forEach(button=>button.addEventListener('click',resetSelection));
        window.addEventListener('pagehide',()=>{if(previewUrl)URL.revokeObjectURL(previewUrl);});
    }
    enhanceProfileChoices(editor);
    editor.dataset.profileReady='true';
    editor.querySelectorAll('[data-length-for]').forEach(counter=>{
        const input=document.getElementById(counter.dataset.lengthFor);
        const update=()=>{counter.textContent=`${Array.from(input.value).length} / ${counter.dataset.lengthMax}`;};
        input.addEventListener('input',update);update();
    });
}
