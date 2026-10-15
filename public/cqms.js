(() => {
    if (window.cqmsInteractions) return;
    window.cqmsInteractions = true;
    const readValue = (input, name) => name.replace(/\]/g, '').split('[').filter(Boolean).reduce((value, key) => value?.[key], input);
    const toggleField = (form, name, visible) => {
        form.querySelectorAll(`[name="${name}"]`).forEach(input => {
            const field = input.closest('.cq-field');
            if (field) field.hidden = !visible;
            if (input.dataset.conditionalRequired === '1') input.required = visible;
        });
    };
    const parseUnits=(value,digits)=>{
            value=String(value).trim().replace(/[٠-٩]/g,c=>String('٠١٢٣٤٥٦٧٨٩'.indexOf(c))).replace(/٫/g,'.');
            if(value.length>20 || !new RegExp(digits?'^\\d+(?:\\.\\d{1,'+digits+'})?$':'^\\d+$').test(value))return null;
            const [whole,fraction='']=value.split('.');return BigInt(whole)*10n**BigInt(digits)+BigInt(fraction.padEnd(digits,'0')||'0');
    };
    const decimalAmount = (amount, precision) => {
        const scale=10n**BigInt(precision), value=BigInt(amount);
        return String(value/scale)+(precision?'.'+String(value%scale).padStart(precision,'0'):'');
    };
    const syncStockTotal = form => {
        const container=form.querySelector('[data-stock-lines]');
        if(!container || !container.querySelector('[data-stock-total]'))return;
        const precision=Number(container.dataset.stockPrecision);
        let total=0n,valid=true;
        for(const row of container.querySelectorAll('[data-stock-line]')){
            const item=row.querySelector('select');
            const quantity=parseUnits(row.querySelector('[name$="[quantity]"]').value,3);
            const priceInput=row.querySelector('[name$="[money__unit_price]"]');
            const price=priceInput?parseUnits(priceInput.value,precision):BigInt(item.selectedOptions[0]?.dataset.stockPrice||'0');
            const lineTotal=row.querySelector('[data-stock-line-total]');
            if(!item.value||quantity===null||price===null){valid=false;if(lineTotal)lineTotal.textContent='—';continue;}
            const amount=(price*quantity+500n)/1000n;
            if(lineTotal)lineTotal.textContent=container.dataset.stockCurrency+' '+decimalAmount(amount,precision);
            total+=amount;
        }
        const scale=10n**BigInt(precision);
        const decimal=String(total/scale)+(precision?'.'+String(total%scale).padStart(precision,'0'):'');
        container.querySelector('[data-stock-total]').textContent=valid?container.dataset.stockCurrency+' '+decimal:'—';
        const checkout=form.querySelector('[name="checkout[money__amount]"]');
        if(checkout && form.querySelector('[name="collect_now"]')?.value==='1')checkout.value=valid?decimal:'';
    };
    const syncReturnTotal = form => {
        const container=form.querySelector('[data-return-lines]');
        if(!container)return;
        let total=0n,valid=true;
        for(const row of container.querySelectorAll('[data-return-row]')) {
            const quantity=parseUnits(row.querySelector('[data-return-quantity]').value||'0',3);
            const disposition=row.querySelector('select');
            if(disposition){disposition.required=quantity!==null && quantity>0n;disposition.closest('.cq-field').hidden=quantity===null || quantity===0n;}
            if(quantity===null){valid=false;continue;}
            const original=BigInt(row.dataset.originalQuantity),amount=BigInt(row.dataset.originalAmount);
            total+=(amount*(BigInt(row.dataset.alreadyReturned)+quantity)+original/2n)/original-BigInt(row.dataset.previousCredit);
        }
        container.querySelector('[data-return-total]').textContent=valid?container.dataset.returnCurrency+' '+decimalAmount(total,Number(container.dataset.returnPrecision)):'—';
    };
    const syncChoices = form => {
        syncStockTotal(form);
        syncReturnTotal(form);
        const itemKind=form.querySelector('[name="kind"]');
        if(form.dataset.operation==='stock-item' && itemKind)toggleField(form,'money__price',itemKind.value!=='material');
        if(form.hasAttribute('data-stock-count')) {
            const counted=parseUnits(form.querySelector('[name="counted_quantity"]').value,3),expected=parseUnits(form.dataset.expected,3);
            const difference=counted===null?null:counted-expected;
            const output=form.querySelector('[data-count-difference]');
            output.textContent=difference===null?'—':(difference<0n?'−':difference>0n?'+':'')+decimalAmount(difference<0n?-difference:difference,3);
            toggleField(form,'money__unit_cost',difference!==null && difference>0n);
        }
        const collect = form.querySelector('[name="collect_now"]');
        const customer=form.querySelector('[name="customer_id"]');
        if (collect && customer) {
            for (const option of collect.options) option.disabled=option.value!=='1' && !customer.value;
            if (!customer.value && collect.value!=='1') collect.value='1';
            const amount=form.querySelector('[name="checkout[money__amount]"]');
            if(amount) amount.readOnly=collect.value==='1';
            syncStockTotal(form);
        }
        const payment=form.querySelector('[data-commerce-payment]');
        const original=form.querySelector('[name="payment_id"]');
        if(payment && original) {
            const selected=original.selectedOptions[0];
            const methodName=form.querySelector('[name="refund_method"]');
            if(methodName)methodName.value=selected?.dataset.methodName||'';
            const maximum=Math.min(Number(payment.dataset.paymentBalance),Number(selected?.dataset.maximum||0));
            payment.dataset.eligible=String(maximum);
            if(form.dataset.originalPayment!==original.value) {
                form.querySelector('[name="money__amount"]').value=decimalAmount(maximum,Number(payment.dataset.paymentPrecision));
                form.dataset.originalPayment=original.value;
            }
        }
        if (collect) {
            form.querySelectorAll('[name^="checkout["]').forEach(input=>{input.disabled=collect.value==='0';input.closest('.cq-field').hidden=collect.value==='0';});
        }
        const policy = form.querySelector('[name="policy"]');
        if (policy) {
            const deposit = policy.value === 'deposit';
            for (const name of ['deposit_kind', 'deposit_display', 'revised_deposit_display']) toggleField(form, name, deposit);
        }
        const method = original || form.querySelector('[name="method_id"], [name="checkout[method_id]"]');
        if (method?.selectedOptions[0]?.dataset.kind) {
            const cash = method.selectedOptions[0].dataset.kind === 'cash';
            for (const name of ['money__tendered', 'checkout[money__tendered]']) toggleField(form, name, cash);
            for (const name of ['external_reference', 'checkout[external_reference]']) {
                toggleField(form, name, !cash);
                const input = form.querySelector(`[name="${name}"]`);
                if (input) input.required = !cash && !input.disabled && method.selectedOptions[0].dataset.reference === '1';
            }
        }
        form.querySelectorAll('[data-cash-warning]').forEach(warning=>warning.hidden=method?.selectedOptions[0]?.dataset.kind!=='cash' || collect?.value==='0');
        if (collect?.value==='0') form.querySelectorAll('[name^="checkout["]').forEach(input=>input.closest('.cq-field').hidden=true);
    };
    // Each group is one task step; unmatched fields stay in the final details group.
    const workflows = {
        'stock-item': [['identity', /^(code|name|unit)$/], ['rules', /^(kind|money__price|active)$/]],
        'stock-adjust': [['details', /^(direction|quantity|money__unit_cost)$/], ['reason', /^reason$/]],
        'material-consume': [['services', /^line_id$/], ['details', /^(kind|quantity)$/], ['reason', /^reason$/]],
        'material-return': [['details', /^quantity$/], ['reason', /^reason$/]],
        supplier: [['identity', /^(name|contact)$/], ['rules', /^active$/]],
        purchase: [['supplier', /^supplier_id$/], ['items', /^lines\[/]],
        'product-sale': [['items', /^lines\[/], ['payment', /^(customer_id|collect_now|checkout\[)/]],
        'purchase-receive': [['details', /^(line_id|quantity)$/]],
        'purchase-return': [['details', /^(line_id|quantity)$/], ['reason', /^reason$/]],
        'product-return': [['details', /^(line_id|quantity|disposition)$/], ['reason', /^reason$/]],
        'supplier-pay': [['payment', /^(money__amount|method_id)$/], ['evidence', /^external_reference$/]],
        'supplier-refund': [['payment', /^(payment_id|money__amount|method_id)$/], ['evidence', /^external_reference$/], ['reason', /^reason$/]],
        'product-collect': [['payment', /^(money__amount|method_id)$/], ['evidence', /^(money__tendered|external_reference)$/]],
        'product-refund': [['payment', /^(payment_id|money__amount|method_id)$/], ['evidence', /^external_reference$/], ['reason', /^reason$/]],
        draft: [['customer', /^(customer_id|notes)$/], ['services', /^lines\[/]],
        'edit-draft': [['customer', /^(customer_id|notes)$/], ['services', /^lines\[/]],
        issue: [['payment', /^(policy|deposit_)/], ['evidence', /^checkout\[/]],
        payment: [['payment', /^(money__amount|method_id)$/], ['evidence', /^(money__tendered|external_reference)$/], ['allocation', /^(allocations\[|correction_id)/]],
        'refund-request': [['payment', /^(money__amount|purpose|method_id)$/], ['allocation', /^allocations\[/], ['reason', /^reason$/]],
        revise: [['payment', /^(policy|deposit_|revised_deposit)/], ['services', /^line\[/], ['reason', /^reason$/]],
        schedule: [['people', /^employee_id$/], ['times', /^(starts_at|ends_at|start_offset|end_offset|break_minutes)$/], ['reason', /^(status|reason)$/]],
        template: [['identity', /^name$/], ['times', /^(start_time|end_time|overnight|break_minutes)$/]],
        generate: [['times', /^template_id$/], ['people', /^employee_ids\[/], ['dates', /^dates\[/]],
        correction: [['times', /^(requested_in|requested_out|start_offset|end_offset)$/], ['reason', /^reason$/]],
        'open-session': [['details', /^drawer_id$/], ['cash', /^money__opening_float$/]],
        'close-session': [['cash', /^money__counted$/], ['reason', /^reason$/]],
        movement: [['cash', /^(kind|money__amount)$/], ['reason', /^(category|reason)$/]],
        service: [['identity', /^(code|name|category|duration)$/], ['payment', /^(money__price|policy|deposit_)/], ['rules', /^active$/]],
        user: [['identity', /^(name|email|employee_code)$/], ['access', /^(password|active|roles\[)/]],
        settings: [['identity', /^organization$/], ['currency', /^(currency|precision|timezone)$/], ['rules', /^receipt_width$/]],
        method: [['identity', /^(code|name)$/], ['rules', /^(kind|reference_required|active)$/]],
        customer: [['identity', /^(name|contact)$/], ['details', /^notes$/]],
        'financial-request': [['details', /^(kind|money__amount)$/], ['reason', /^reason$/]],
        credit: [['payment', /^money__amount$/], ['reason', /^reason$/]],
        assign: [['people', /^employee_id$/], ['reason', /^reason$/]],
        'link-customer': [['customer', /^customer_id$/], ['reason', /^reason$/]],
    };
    let errorNumber = 0;
    const updateFieldError = input => {
        const form = input.closest('form.cq-form');
        if (!form) return true;
        const valid = input.disabled || input.type === 'hidden' || input.closest('.cq-field')?.hidden || input.validity.valid;
        let error = input.dataset.errorId ? document.getElementById(input.dataset.errorId) : null;
        if (valid) {
            error?.remove();
            if (input.dataset.errorId) {
                const descriptions = (input.getAttribute('aria-describedby') || '').split(' ').filter(id => id && id !== input.dataset.errorId);
                if (descriptions.length) input.setAttribute('aria-describedby', descriptions.join(' ')); else input.removeAttribute('aria-describedby');
            }
            input.removeAttribute('aria-invalid'); delete input.dataset.errorId;
            return true;
        }
        const messages = JSON.parse(form.dataset.validationMessages);
        const field = input.getAttribute('aria-label') || input.closest('label')?.querySelector('span')?.textContent || input.name;
        const state = input.validity;
        const key = state.valueMissing ? (input.tagName === 'SELECT' || input.type === 'checkbox' ? 'choice' : 'required') : state.typeMismatch ? (input.type === 'email' ? 'email' : 'url') : state.rangeUnderflow ? 'min' : state.rangeOverflow ? 'max' : state.tooShort ? 'short' : state.tooLong ? 'long' : 'invalid';
        const value = {min:input.min, max:input.max, short:input.minLength, long:input.maxLength}[key] ?? '';
        if (!error) {
            error = document.createElement('p'); error.className = 'cq-field-error'; error.id = `cq-field-error-${++errorNumber}`; error.setAttribute('role','alert');
            input.after(error); input.dataset.errorId = error.id;
            input.setAttribute('aria-describedby', [input.getAttribute('aria-describedby'), error.id].filter(Boolean).join(' '));
        }
        error.textContent = messages[key].replace(':field',field).replace(':value',String(value));
        input.setAttribute('aria-invalid','true');
        return false;
    };
    const validateStep = (form, index) => {
        const steps = Array.from(form.querySelectorAll('.cq-wizard-step'));
        const scopes = steps.length ? (index === undefined ? steps : [steps[index]]) : [form];
        for (const scope of scopes) {
            let firstInvalid;
            for (const input of scope?.querySelectorAll('input,select,textarea') || []) {
                if (!updateFieldError(input)) firstInvalid ??= input;
            }
            if (firstInvalid) {
                if (steps.length) showStep(form, steps.indexOf(scope));
                for (let parent = firstInvalid.parentElement; parent && parent !== form; parent = parent.parentElement) if (parent.tagName === 'DETAILS') parent.open = true;
                firstInvalid.focus();
                return false;
            }
        }
        return true;
    };
    const showStep = (form, index, focus = true) => {
        const steps = Array.from(form.querySelectorAll('.cq-wizard-step'));
        const reviewing = index === steps.length;
        form.dataset.wizardIndex = String(index);
        steps.forEach((step, number) => step.hidden = number !== index);
        form.querySelector('.cq-form-fields').hidden = reviewing;
        form.querySelector('.cq-confirm-panel').hidden = !reviewing;
        form.querySelector('.cq-wizard-controls').hidden = reviewing;
        form.querySelector('[data-wizard-back]').hidden = index === 0;
        form.querySelector('[data-wizard-next]').hidden = index >= steps.length - 1;
        form.querySelector('[data-review-start]').hidden = reviewing || index < steps.length - 1;
        form.querySelectorAll('[data-wizard-go]').forEach(button => {
            const active = Number(button.dataset.wizardGo) === index;
            if (active) button.setAttribute('aria-current', 'step'); else button.removeAttribute('aria-current');
            button.closest('li').classList.toggle('cq-step-complete', Number(button.dataset.wizardGo) < index);
        });
        const labels = JSON.parse(form.dataset.wizardLabels);
        form.querySelector('[data-wizard-status]').textContent = `${labels.step} ${index + 1} / ${steps.length + 1} · ${reviewing ? labels.review : steps[index].dataset.stepLabel}`;
        if (focus) (reviewing ? form.querySelector('.cq-confirm-panel') : steps[index].querySelector('h4')).focus();
    };
    const buildWizard = form => {
        if (!form.hasAttribute('data-guided') || form.dataset.wizardReady) return;
        const labels = JSON.parse(form.dataset.wizardLabels);
        const fields = form.querySelector('.cq-form-fields');
        const rules = form.hasAttribute('data-compact-guided') ? [['details', /.*/]] : workflows[form.dataset.operation] || [['details', /.*/]];
        const groups = rules.map(([key, pattern]) => ({key, pattern, elements: []}));
        for (const child of Array.from(fields.children)) {
            const inputs = child.matches('input,select,textarea') ? [child] : Array.from(child.querySelectorAll('input,select,textarea'));
            const name = inputs.find(input => input.type !== 'hidden')?.name;
            if (!name) { (groups.find(group => group.key === 'services') || groups[groups.length - 1]).elements.push(child); continue; }
            const group = groups.find(group => group.pattern.test(name)) || groups[groups.length - 1];
            group.elements.push(child);
        }
        const progress = form.querySelector('.cq-form-guide ol'); progress.replaceChildren();
        let count = 0;
        for (const group of groups.filter(group => group.elements.length || groups.every(item => !item.elements.length))) {
            const step = document.createElement('section'); step.className = 'cq-wizard-step'; step.dataset.stepLabel = labels[group.key];
            const heading = document.createElement('h4'); heading.textContent = labels[group.key]; heading.tabIndex = -1;
            step.append(heading, ...group.elements); fields.append(step);
            const item = document.createElement('li'); const button = document.createElement('button'); button.type = 'button'; button.dataset.wizardGo = String(count++); button.textContent = labels[group.key]; item.append(button); progress.append(item);
        }
        const item = document.createElement('li'); const button = document.createElement('button'); button.type = 'button'; button.dataset.wizardGo = String(count); button.textContent = labels.review; item.append(button); progress.append(item);
        form.dataset.wizardReady = '1'; form.noValidate = true;
        form.querySelector('[data-wizard-status]').hidden = false;
        showStep(form, 0, false);
    };
    const restore = () => {
        document.querySelectorAll('form.cq-form').forEach(form => {
            form.noValidate = true;
            const customer=form.querySelector('[name="customer_id"]');
            if(form.dataset.operation==='draft' && customer && !form.dataset.customerInitialized) {
                if(!form.dataset.restore)customer.value='';
                form.dataset.customerInitialized='1';
            }
            const serviceLines=form.querySelector('#order-lines');
            if (form.dataset.restore && !form.dataset.restored && !form.dataset.restoring) {
                form.dataset.restoring = '1';
                const values = JSON.parse(form.dataset.restore);
                const lines = form.querySelector('#order-lines');
                if (lines && values.lines && window.cqAddLine) {
                    const count=Math.max(1,Object.keys(values.lines).length);
                    while (lines.children.length > count)lines.lastElementChild.remove();
                    while (lines.children.length < count)window.cqAddLine();
                }
                form.querySelectorAll('input,select,textarea').forEach(input => {
                    const value = readValue(values, input.name);
                    if (value === undefined || input.type === 'hidden') return;
                    if (input.type === 'checkbox') input.checked = Array.isArray(value) ? value.map(String).includes(input.value) : String(value) === input.value;
                    else input.value = value ?? '';
                    if (value !== '' && value !== null) {
                        const advanced = input.closest('details.cq-advanced');
                        if (advanced) advanced.open = true;
                    }
                });
                for (let parent = form.parentElement; parent; parent = parent.parentElement) if (parent.tagName === 'DETAILS') parent.open = true;
                if(values.payment_id !== undefined)form.dataset.originalPayment=String(values.payment_id);
                form.dataset.restored = '1'; delete form.dataset.restoring;
                form.scrollIntoView({block:'center'});
            }
            if(serviceLines)serviceLines.querySelectorAll('[data-remove-service-line]').forEach(button=>button.disabled=serviceLines.children.length===1);
            form.querySelectorAll('select').forEach(select => {
                if (select.options.length <= 8 || select.dataset.searchReady) return;
                select.dataset.searchReady = '1';
                const options = Array.from(select.options);
                const search = document.createElement('input');
                search.dataset.choiceSearch = '1';
                search.type = 'search'; search.placeholder = select.dataset.searchLabel;
                search.setAttribute('aria-label', select.dataset.searchLabel);
                search.addEventListener('input', () => {
                    const current = select.value;
                    options.forEach(option => { option.hidden = !!search.value && !option.textContent.toLocaleLowerCase().includes(search.value.toLocaleLowerCase()) && option.value !== current && option.value !== ''; });
                });
                select.before(search);
            });
            syncChoices(form);
            if (!form.dataset.restoring) buildWizard(form);
        });
    };
    document.addEventListener('change', event => {
        const form = event.target.closest('form.cq-form');
        if (form) {
            const offsetName = {starts_at:'start_offset', ends_at:'end_offset', requested_in:'start_offset', requested_out:'end_offset'}[event.target.name];
            if (offsetName) {
                const offset = form.querySelector(`[name="${offsetName}"]`);
                if (offset) offset.value = '';
            }
            syncChoices(form);
            form.querySelectorAll('[aria-invalid="true"]').forEach(updateFieldError);
        }
    });
    document.addEventListener('input', event => {
        const form=event.target.closest('form.cq-form');
        if(form)syncChoices(form);
        if (event.target.matches('form.cq-form [aria-invalid="true"]')) updateFieldError(event.target);
    });
    const saveInlineSupplier = async form => {
        form.dataset.submitting='1';form.setAttribute('aria-busy','true');
        form.querySelectorAll('button[type="submit"]').forEach(button=>button.disabled=true);
        let error=form.querySelector('[data-inline-error]');
        if(!error){error=document.createElement('div');error.dataset.inlineError='1';error.className='cq-errors';error.setAttribute('role','alert');form.prepend(error);}
        error.hidden=true;
        try {
            const response=await fetch(form.action,{method:'POST',headers:{Accept:'application/json'},body:new FormData(form)});
            const result=await response.json();
            if(!response.ok)throw new Error(Object.values(result.errors||{}).flat().join(' ')||result.message||String(response.status));
            const purchase=document.querySelector('form[data-operation="purchase"]');
            if(!purchase){location.reload();return;}
            const select=purchase.querySelector('[name="supplier_id"]');
            const name=form.querySelector('[name="name"]').value;
            const contact=form.querySelector('[name="contact"]').value;
            const option=new Option(name+' · '+contact,String(result.id),true,true);
            select.add(option);select.value=String(result.id);
            select.dispatchEvent(new Event('change',{bubbles:true}));
            form.reset();form.querySelector('[name="request_key"]').value=result.next_request_key;
            if(form.dataset.wizardReady)showStep(form,0,false);
            form.closest('details').open=false;
            purchase.scrollIntoView({block:'center'});select.focus({preventScroll:true});
        } catch(problem) {
            error.textContent=problem.message;error.hidden=false;
            if(form.dataset.wizardReady)showStep(form,0,false);
        } finally {
            delete form.dataset.submitting;form.removeAttribute('aria-busy');
            form.querySelectorAll('button[type="submit"]').forEach(button=>button.disabled=false);
        }
    };
    document.addEventListener('submit', event => {
        const form = event.target;
        if (!form.matches('form.cq-form')) return;
        if (form.dataset.submitting === '1') { event.preventDefault(); return; }
        if (form.hasAttribute('data-guided') && event.submitter?.hasAttribute('data-review-confirm') !== true) {
            event.preventDefault();
            const current = Number(form.dataset.wizardIndex);
            if (current < form.querySelectorAll('.cq-wizard-step').length - 1) {
                if (validateStep(form, current)) showStep(form, current + 1);
                return;
            }
            if (!validateStep(form)) return;
            const list = form.querySelector('[data-review-values]');
            list.replaceChildren();
            form.querySelectorAll('input,select,textarea').forEach(input => {
                if (!input.name || (input.type === 'hidden' && !input.dataset.reviewValue) || input.type === 'password' || input.closest('.cq-field')?.hidden || (input.type === 'checkbox' && !input.checked) || !input.value) return;
                const label = input.dataset.reviewLabel || input.getAttribute('aria-label') || input.closest('label')?.textContent.trim();
                if (!label) return;
                const term = document.createElement('dt'); term.textContent = label;
                const value = document.createElement('dd'); value.textContent = input.dataset.reviewValue || (input.tagName === 'SELECT' ? input.selectedOptions[0]?.textContent.trim() : input.type === 'checkbox' ? input.closest('label')?.textContent.trim() : input.value);
                list.append(term, value);
            });
            form.querySelectorAll('[data-stock-total], [data-return-total], [data-count-difference]').forEach(output=>{
                const term=document.createElement('dt');term.textContent=output.parentElement.childNodes[0].textContent.trim();
                const value=document.createElement('dd');value.textContent=output.textContent;list.append(term,value);
            });
            const context = [form.closest('.cq-card')?.querySelector('h3')?.textContent, form.closest('.cq-detail')?.querySelector('summary,strong')?.textContent, document.querySelector('.cq-hero h2 bdi')?.textContent || form.closest('.cq-card')?.querySelector('bdi')?.textContent].filter(Boolean).join(' · ');
            form.querySelector('[data-review-context]').textContent = context || '';
            showStep(form, form.querySelectorAll('.cq-wizard-step').length);
            return;
        }
        if (!validateStep(form)) { event.preventDefault(); return; }
        if(form.hasAttribute('data-inline-supplier')) {
            event.preventDefault();
            saveInlineSupplier(form);
            return;
        }
        form.dataset.submitting = '1';
        form.setAttribute('aria-busy','true');
        form.querySelectorAll('button[type="submit"]').forEach(button => { button.disabled = true; });
    });
    document.addEventListener('click', event => {
        const back = event.target.closest('[data-review-back]');
        if (back) {
            const form = back.closest('form');
            showStep(form, form.querySelectorAll('.cq-wizard-step').length - 1);
        }
        const navigation = event.target.closest('[data-wizard-next], [data-wizard-back], [data-wizard-go]');
        if (navigation) {
            const form = navigation.closest('form');
            const current = Number(form.dataset.wizardIndex);
            const target = navigation.hasAttribute('data-wizard-go') ? Number(navigation.dataset.wizardGo) : current + (navigation.hasAttribute('data-wizard-next') ? 1 : -1);
            if (target > current) {
                for (let index = current; index < target; index++) if (!validateStep(form, index)) return;
            }
            if (target === form.querySelectorAll('.cq-wizard-step').length) form.requestSubmit(form.querySelector('[data-review-start]'));
            else showStep(form, target);
        }
        const supplierButton=event.target.closest('[data-show-supplier]');
        if(supplierButton){const supplier=document.querySelector('[data-inline-supplier]');supplier.closest('details').open=true;supplier.scrollIntoView({block:'center'});supplier.querySelector('[name="name"]').focus();}
        const receiveAll=event.target.closest('[data-receive-all]');
        if(receiveAll){receiveAll.closest('form').querySelectorAll('[data-remaining]').forEach(input=>{input.value=input.dataset.remaining;input.dispatchEvent(new Event('input',{bubbles:true}));});}
        const remainingButton=event.target.closest('[data-pay-remaining]');
        if(remainingButton){const payment=remainingButton.closest('[data-commerce-payment]');payment.querySelector('[name="money__amount"]').value=decimalAmount(payment.dataset.eligible||payment.dataset.paymentBalance,Number(payment.dataset.paymentPrecision));}
        const serviceRemove=event.target.closest('[data-remove-service-line]');
        if(serviceRemove) {
            const container=serviceRemove.closest('#order-lines');
            if(container && container.children.length>1) {
                const row=serviceRemove.closest('[data-line]');
                const next=row.nextElementSibling || row.previousElementSibling;
                row.remove();
                Array.from(container.children).forEach((line,index)=>line.querySelectorAll('[name]').forEach(input=>input.name=input.name.replace(/lines\[\d+\]/,'lines['+index+']')));
                document.dispatchEvent(new Event('cqms:forms-updated'));
                next.querySelector('select').focus({preventScroll:true});
            }
        }
        const stockAdd=event.target.closest('[data-add-stock-line]');
        if(stockAdd){
            const container=stockAdd.closest('[data-stock-lines]');const row=container.querySelector('[data-stock-line]').cloneNode(true);
            row.querySelectorAll('[data-choice-search], .cq-field-error').forEach(el=>el.remove());
            row.querySelectorAll('input,select').forEach(el=>{delete el.dataset.searchReady;delete el.dataset.errorId;if(el.options)Array.from(el.options).forEach(option=>option.hidden=false);el.removeAttribute('aria-invalid');el.removeAttribute('aria-describedby');el.value=el.name.endsWith('[quantity]')?'1':el.name.endsWith('[kind]')?'consumption':'';});
            container.insertBefore(row,stockAdd);
            container.querySelectorAll('[data-stock-line]').forEach((line,index)=>line.querySelectorAll('[name]').forEach(el=>el.name=el.name.replace(/lines\[\d+\]/,'lines['+index+']')));
            document.dispatchEvent(new Event('cqms:forms-updated'));
        }
        const stockRemove=event.target.closest('[data-remove-stock-line]');
        if(stockRemove){const container=stockRemove.closest('[data-stock-lines]');if(container.querySelectorAll('[data-stock-line]').length>1){stockRemove.closest('[data-stock-line]').remove();container.querySelectorAll('[data-stock-line]').forEach((line,index)=>line.querySelectorAll('[name]').forEach(el=>el.name=el.name.replace(/lines\[\d+\]/,'lines['+index+']')));syncStockTotal(container.closest('form'));}}
        const add = event.target.closest('[data-add-shift]');
        if (add) {
            const form = document.querySelector('#new-assignment form');
            form.querySelector('[name="employee_id"]').value = add.dataset.employee;
            form.querySelector('[name="starts_at"]').value = `${add.dataset.date}T09:00`;
            form.querySelector('[name="ends_at"]').value = `${add.dataset.date}T17:00`;
            const steps = Array.from(form.querySelectorAll('.cq-wizard-step'));
            const index = steps.findIndex(step => step.querySelector('[name="starts_at"]'));
            if (index >= 0) showStep(form, index, false);
            form.scrollIntoView({behavior:'smooth',block:'center'});
            form.querySelector('[name="starts_at"]').focus({preventScroll:true});
        }
        const link = event.target.closest('a[href*="#"]');
        if (link) {
            const url = new URL(link.href);
            if (url.pathname === location.pathname && url.search === location.search && url.hash) {
                const target = document.getElementById(decodeURIComponent(url.hash.slice(1)));
                if (target) {
                    if (target.tagName === 'DETAILS') target.open = true;
                    for (let parent = target.parentElement; parent; parent = parent.parentElement) if (parent.tagName === 'DETAILS') parent.open = true;
                    target.setAttribute('tabindex','-1'); target.focus({preventScroll:true});
                }
            }
        }
    });
    const revealHash = () => {
        const target = document.getElementById(decodeURIComponent(location.hash.slice(1)));
        if (target?.tagName === 'DETAILS') target.open = true;
    };
    const printDetails = printing => document.querySelectorAll('.cq-chart-data').forEach(details => {
        if (printing) { details.dataset.wasOpen = details.open ? '1' : '0'; details.open = true; }
        else if (details.dataset.wasOpen !== undefined) { details.open = details.dataset.wasOpen === '1'; delete details.dataset.wasOpen; }
    });
    window.matchMedia('print').addEventListener('change', event => printDetails(event.matches));
    window.addEventListener('beforeprint', () => { if (!window.matchMedia('print').matches) printDetails(true); });
    window.addEventListener('afterprint', () => { if (!window.matchMedia('print').matches) printDetails(false); });
    document.addEventListener('cqms:forms-updated', restore);
    document.addEventListener('livewire:navigated', () => { restore(); revealHash(); });
    window.addEventListener('pageshow', () => {
        document.querySelectorAll('[data-submitting]').forEach(form => { delete form.dataset.submitting; form.removeAttribute('aria-busy'); form.querySelectorAll('button[type="submit"]').forEach(button => button.disabled=false); });
        restore(); revealHash();
    });
    if (document.readyState !== 'loading') restore(); else document.addEventListener('DOMContentLoaded', restore);
})();
