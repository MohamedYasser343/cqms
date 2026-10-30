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
    const discountTotal = (form, subtotal, precision, currency, valid) => {
        const panel=form.querySelector('[data-sale-discount]');
        if(!panel)return {total:subtotal,valid};
        const kind=panel.querySelector('[name="discount[kind]"]').value;
        const fixed=panel.querySelector('[name="discount[money__amount]"]'),percent=panel.querySelector('[name="discount[percent]"]');
        fixed.disabled=kind!=='fixed';fixed.required=kind==='fixed';fixed.closest('.cq-field').hidden=kind!=='fixed';
        percent.disabled=kind!=='percent';percent.required=kind==='percent';percent.closest('.cq-field').hidden=kind!=='percent';
        const input=kind==='fixed'?fixed:percent;
        const value=kind?parseUnits(input.value,kind==='percent'?2:precision):0n;
        const discount=kind==='percent'&&value!==null?(subtotal*value+5000n)/10000n:value;
        const good=value!==null&&discount>=0n&&discount<=subtotal&&(kind!=='percent'||value<=10000n);
        form.dataset.zeroTotal=valid&&good&&subtotal-discount===0n?'1':'0';
        panel.dataset.invalid=good?'0':'1';
        panel.querySelector('[data-discount-error]').hidden=good||!input.value||!valid;
        fixed.setCustomValidity('');percent.setCustomValidity('');
        if(kind&&!good&&input.value)input.setCustomValidity(panel.dataset.discountErrorLabel);
        panel.querySelector('[data-discount-breakdown]').hidden=!kind;
        panel.querySelector('[data-discount-free]').hidden=form.dataset.zeroTotal!=='1';
        panel.querySelector('[data-discount-subtotal]').textContent=valid?currency+' '+decimalAmount(subtotal,precision):'—';
        panel.querySelector('[data-discount-amount]').textContent=valid&&good?'− '+currency+' '+decimalAmount(discount,precision):'—';
        panel.querySelector('[data-discount-summary]').textContent=kind?panel.dataset.discountLabel+' · '+(good?(kind==='percent'?decimalAmount(value,2)+'%':currency+' '+decimalAmount(discount,precision)):'—'):panel.dataset.discountEmptyLabel;
        return {total:good?subtotal-discount:subtotal,valid:valid&&good};
    };
    const syncStockTotal = form => {
        const container=form.querySelector('[data-stock-lines]');
        if(!container || !container.querySelector('[data-stock-total]'))return;
        container.querySelectorAll('[data-remove-stock-line]').forEach(button=>button.hidden=container.querySelectorAll('[data-stock-line]').length===1);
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
        const discounted=discountTotal(form,total,precision,container.dataset.stockCurrency,valid);total=discounted.total;valid=discounted.valid;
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
    const syncServiceTotal = form => {
        const lines=form.querySelector('[data-service-lines]');
        if(!lines)return;
        let total=0n,valid=true;
        for(const row of lines.querySelectorAll('[data-line]')) {
            const service=row.querySelector('[name$="[service_id]"]');
            if(!service.value){valid=false;const output=row.querySelector('[data-service-row-price]');if(output)output.textContent='—';continue;}
            const override=row.querySelector(service.value==='other'?'[name$="[money__custom_price]"]':'[name$="[money__quoted]"]');
            const price=override?.value?parseUnits(override.value,Number(lines.dataset.precision)):BigInt(service.selectedOptions[0].dataset.price);
            if(price===null){valid=false;const output=row.querySelector('[data-service-row-price]');if(output)output.textContent='—';continue;}total+=price;
            const output=row.querySelector('[data-service-row-price]');if(output)output.textContent=lines.dataset.currency+' '+decimalAmount(price,Number(lines.dataset.precision));
        }
        const discounted=discountTotal(form,total,Number(lines.dataset.precision),lines.dataset.currency,valid);total=discounted.total;valid=discounted.valid;
        const display=valid?decimalAmount(total,Number(lines.dataset.precision)):'';
        form.querySelector('[data-service-total]').textContent=valid?lines.dataset.currency+' '+display:'—';
        const amount=form.querySelector('[name="checkout[money__amount]"]');
        if(form.querySelector('[name="collect_now"]').value==='1')amount.value=display;
    };
    const normalizeChoice = value => value.toLocaleLowerCase().normalize('NFKD').replace(/[\u064b-\u065f\u0670]/g, '').replace(/[أإآ]/g, 'ا');
    const entryRows = form => Array.from(form.querySelectorAll('[data-service-lines] > [data-line], [data-stock-lines] > [data-stock-line]'));
    const entrySelect = row => row.querySelector('[name$="[service_id]"], [name$="[item_id]"]');
    const renderCatalog = form => {
        const catalog=form.querySelector('[data-entry-catalog]');
        if(!catalog)return;
        const query=normalizeChoice(catalog.querySelector('[data-catalog-search]').value);
        const matches=form.cqCatalog.filter(item=>normalizeChoice(item.name+' '+item.code).includes(query));
        const grid=catalog.querySelector('[data-catalog-grid]');
        grid.replaceChildren();
        for(const item of matches.slice(0,form.cqCatalogLimit)) {
            const button=document.createElement('button');button.type='button';button.className='cq-catalog-item';button.dataset.catalogItem=item.id;
            button.setAttribute('aria-label',catalog.dataset.addLabel.replace(':item',item.name));
            const title=document.createElement('strong');title.textContent=item.name;
            const detail=document.createElement('span');
            if(form.dataset.entryWorkspace==='service'||form.dataset.entryWorkspace==='sale')detail.textContent=form.cqCurrency+' '+decimalAmount(item.price,form.cqPrecision);
            else detail.textContent=item.unit;
            button.append(title,detail);
            button.setAttribute('aria-label',button.getAttribute('aria-label')+', '+detail.textContent);
            if(form.dataset.entryWorkspace!=='service') {
                const stock=document.createElement('small');const quantity=decimalAmount(item.quantity,3).replace(/\.?0+$/,'');
                stock.textContent=item.quantity>0n?catalog.dataset.stockLabel+': '+quantity+' '+item.unit:catalog.dataset.unavailableLabel;
                if(item.quantity<=0n&&form.dataset.entryWorkspace==='sale'){button.disabled=true;button.classList.add('cq-unavailable');}
                button.append(stock);
                button.setAttribute('aria-label',button.getAttribute('aria-label')+', '+stock.textContent);
            }
            grid.append(button);
        }
        catalog.querySelector('[data-catalog-empty]').hidden=matches.length!==0;
        catalog.querySelector('[data-catalog-more]').hidden=matches.length<=form.cqCatalogLimit;
        catalog.querySelector('[data-catalog-status]').textContent=String(matches.length);
    };
    const initializeEntry = form => {
        if(!form.dataset.entryWorkspace||form.dataset.entryReady)return;
        form.dataset.entryReady='1';
        const source=entrySelect(entryRows(form)[0]);
        const container=form.querySelector('[data-service-lines], [data-stock-lines]');
        form.cqPrecision=Number(container.dataset.precision??container.dataset.stockPrecision);
        form.cqCurrency=container.dataset.currency??container.dataset.stockCurrency;
        form.cqCatalog=Array.from(source.options).filter(option=>option.value&&option.value!=='other').map(option=>({id:option.value,name:option.dataset.name||option.textContent,code:option.dataset.code||'',price:BigInt(option.dataset.price??option.dataset.stockPrice??0),quantity:BigInt(option.dataset.quantity??0),unit:option.dataset.unit||''}));
        form.cqCatalogLimit=12;
        const catalog=form.querySelector('[data-entry-catalog]');catalog.hidden=false;renderCatalog(form);
        const initial=new URLSearchParams(location.search).get('item');
        if(form.dataset.entryWorkspace!=='service'&&!form.dataset.restore&&form.cqCatalog.some(item=>item.id===initial&&(form.dataset.entryWorkspace==='purchase'||item.quantity>0n)))source.value=initial;
        const mobile=document.createElement('div');mobile.className='cq-mobile-summary';mobile.hidden=true;
        const mobileTotal=document.createElement('strong');mobileTotal.dataset.mobileTotal='1';
        const jump=document.createElement('button');jump.type='button';jump.className='cq-button';jump.textContent=form.querySelector('.cq-checkout h2').textContent;
        jump.addEventListener('click',()=>{const checkout=form.querySelector('.cq-checkout');checkout.scrollIntoView({block:'start',behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'instant':'smooth'});const heading=checkout.querySelector('h2');heading.tabIndex=-1;heading.focus({preventScroll:true});});
        mobile.append(mobileTotal,jump);form.querySelector('.cq-entry-layout').append(mobile);
        const observer=new IntersectionObserver(entries=>{form.dataset.checkoutVisible=entries[0].isIntersecting?'1':'0';syncEntry(form);},{threshold:0.1});observer.observe(form.querySelector('.cq-checkout'));
        const search=catalog.querySelector('[data-catalog-search]');
        search.addEventListener('input',()=>{form.cqCatalogLimit=12;renderCatalog(form);});
        form.querySelector('[data-entry-submit]').append(form.querySelector(':scope > [data-review-start]'));
        form.querySelectorAll('[data-entry-choice]').forEach(select=>{
            const field=select.closest('.cq-field');field.classList.add('cq-native-choice');select.setAttribute('aria-hidden','true');select.tabIndex=-1;
            const group=document.createElement('div');group.className='cq-choice-group';group.dataset.entryChoiceGroup=select.name;group.setAttribute('role','group');group.setAttribute('aria-label',select.getAttribute('aria-label')+' · '+catalog.dataset.choicesLabel);
            const label=document.createElement('span');label.className='cq-choice-label';label.textContent=select.getAttribute('aria-label');group.append(label);
            for(const option of select.options){const button=document.createElement('button');button.type='button';button.dataset.choiceValue=option.value;button.textContent=option.dataset.choiceLabel||option.textContent;button.setAttribute('aria-pressed',String(select.value===option.value));group.append(button);}
            field.after(group);
        });
    };
    const syncEntry = form => {
        if(!form.dataset.entryReady)return;
        const rows=entryRows(form),chosen=rows.filter(row=>entrySelect(row).value);
        for(const row of rows){
            const select=entrySelect(row),selector=row.querySelector('.cq-row-selector');
            const custom=row.querySelector('[data-custom-service]');
            if(custom){custom.hidden=select.value!=='other';custom.querySelectorAll('input').forEach(input=>{input.disabled=custom.hidden;input.required=!custom.hidden;});}
            const overrides=row.querySelector('.cq-row-price-options .cq-advanced');
            if(overrides){overrides.hidden=select.value==='other';overrides.querySelectorAll('input').forEach(input=>input.disabled=select.value==='other');}
            if(select.value)row.dataset.selected='1';else if(row.dataset.selected)row.dataset.manual='1';
            row.hidden=!select.value&&!row.dataset.manual;
            if(selector){
                const title=selector.querySelector('[data-row-name]');title.textContent=select.selectedOptions[0]?.dataset.name||select.selectedOptions[0]?.textContent||'';
                if(row.dataset.summaryValue!==select.value){selector.open=!select.value;row.dataset.summaryValue=select.value;}
            }
            const quantity=row.querySelector('[name$="[quantity]"]');
            if(quantity){
                const label=quantity.closest('.cq-field').querySelector(':scope > span');let unit=label.querySelector('[data-quantity-unit]');
                if(!unit){unit=document.createElement('small');unit.dataset.quantityUnit='1';label.append(' ',unit);}
                const stockUnit=select.selectedOptions[0]?.dataset.unit||'';unit.textContent=stockUnit?'('+stockUnit+')':'';
            }
            row.querySelectorAll('[data-remove-service-line], [data-remove-stock-line]').forEach(button=>{button.hidden=row.hidden;button.disabled=row.hidden;});
        }
        form.querySelector('[data-entry-count]').textContent=String(chosen.length);
        form.querySelector('[data-entry-empty]').hidden=chosen.length>0;
        form.querySelector('[data-review-start]').disabled=chosen.length===0||form.querySelector('[data-sale-discount]')?.dataset.invalid==='1';
        const saveHint=form.querySelector('[data-save-hint]');if(saveHint)saveHint.textContent=chosen.length?saveHint.dataset.readyHint:saveHint.dataset.emptyHint;
        form.querySelectorAll('[data-catalog-item]').forEach(button=>{
            const selected=chosen.filter(row=>entrySelect(row).value===button.dataset.catalogItem);
            button.classList.toggle('cq-is-selected',selected.length>0);
            if(form.dataset.entryWorkspace==='service')button.setAttribute('aria-pressed',String(selected.length>0));
        });
        form.querySelectorAll('[data-entry-choice-group]').forEach(group=>{
            const select=form.querySelector(`[name="${group.dataset.entryChoiceGroup}"]`);group.hidden=select.disabled||select.closest('.cq-field').hidden;
            group.querySelectorAll('button').forEach(button=>{const option=Array.from(select.options).find(option=>option.value===button.dataset.choiceValue);button.disabled=option.disabled;button.setAttribute('aria-pressed',String(select.value===option.value));});
        });
        const customerHint=form.querySelector('[data-customer-details] summary small');if(customerHint)customerHint.hidden=form.querySelector('[name="collect_now"]')?.value!=='1';
        const payment=form.querySelector('[data-entry-payment]');
        if(payment)payment.hidden=form.querySelector('[name="collect_now"]')?.value==='0'||form.querySelector('[name="pay_now"]')?.value==='0'||form.dataset.zeroTotal==='1';
        const stockTotal=form.querySelector('[data-stock-total]'),total=form.querySelector('[data-entry-total]');
        if(stockTotal&&total)total.textContent=stockTotal.textContent;
        const mobile=form.querySelector('.cq-mobile-summary');mobile.hidden=chosen.length===0||form.dataset.checkoutVisible==='1';
        form.querySelector('[data-mobile-total]').textContent=(form.querySelector('[data-service-total]')||total).textContent;
        const change=form.querySelector('[data-entry-change]');
        if(change){const tender=parseUnits(form.querySelector('[name="checkout[money__tendered]"]').value,form.cqPrecision),amount=parseUnits(form.querySelector('[name="checkout[money__amount]"]').value,form.cqPrecision);change.textContent=tender!==null&&amount!==null&&tender>=amount?form.cqCurrency+' '+decimalAmount(tender-amount,form.cqPrecision):'—';}
    };
    const syncCashHandover = form => {
        if (!form.hasAttribute('data-cash-close')) return;
        const precision = Number(form.dataset.cashPrecision);
        const counted = parseUnits(form.querySelector('[name="money__counted"]').value, precision);
        const difference = counted === null ? null : counted - BigInt(form.dataset.expectedCash);
        const needsReason = form.dataset.forcedClose === '1' || (difference !== null && difference !== 0n);
        toggleField(form, 'reason', needsReason);
        const reason = form.querySelector('[name="reason"]');
        reason.required = needsReason;
        reason.disabled = !needsReason;
        const labels = JSON.parse(form.dataset.cashLabels);
        const output = form.querySelector('[data-cash-difference]');
        output.dataset.state = difference === null ? 'empty' : difference === 0n ? 'matched' : 'different';
        output.textContent = difference === null ? labels.empty : difference === 0n ? labels.matches :
            (difference < 0n ? labels.short : labels.over) + ' ' + form.dataset.cashCurrency + ' ' + decimalAmount(difference < 0n ? -difference : difference, precision);
    };
    const syncChoices = form => {
        syncCashHandover(form);
        syncStockTotal(form);
        syncServiceTotal(form);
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
            if(form.dataset.operation==='service-order') {
                const needsCustomer=collect.value!=='1'&&!customer.value&&form.dataset.zeroTotal!=='1';
                form.querySelector('[data-new-customer]').hidden=Boolean(customer.value);
                for(const name of ['customer[name]','customer[contact]']) {
                    const field=form.querySelector(`[name="${name}"]`);field.required=needsCustomer;field.disabled=Boolean(customer.value);
                }
                if(needsCustomer)form.querySelector('[data-customer-details]').open=true;
            } else {
                if(form.dataset.entryWorkspace){customer.required=collect.value!=='1'&&form.dataset.zeroTotal!=='1';if(customer.required)form.querySelector('[data-customer-details]').open=true;}
                else {for (const option of collect.options) option.disabled=option.value!=='1' && !customer.value;if (!customer.value && collect.value!=='1') collect.value='1';}
            }
            const amount=form.querySelector('[name="checkout[money__amount]"]');
            if(amount){amount.readOnly=collect.value==='1';amount.required=collect.value==='2';}
            syncStockTotal(form);syncServiceTotal(form);
        }
        const received=form.querySelector('[name="received_now"]'),pay=form.querySelector('[name="pay_now"]');
        if(received&&pay){
            pay.querySelector('option[value="1"]').disabled=received.value==='0';
            if(received.value==='0')pay.value='0';
            form.querySelectorAll('[name^="checkout["]').forEach(input=>{input.disabled=pay.value==='0';input.closest('.cq-field').hidden=pay.value==='0';});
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
            form.querySelectorAll('[name^="checkout["]').forEach(input=>{input.disabled=collect.value==='0'||form.dataset.zeroTotal==='1';input.closest('.cq-field').hidden=collect.value==='0'||form.dataset.zeroTotal==='1';});
        }
        const policy = form.querySelector('[name="policy"]');
        if (policy) {
            const deposit = policy.value === 'deposit';
            for (const name of ['deposit_kind', 'deposit_display', 'revised_deposit_display']) toggleField(form, name, deposit);
        }
        const method = original || form.querySelector('[name="method_id"], [name="checkout[method_id]"]');
        if (method?.selectedOptions[0]?.dataset.kind) {
            const cash = method.selectedOptions[0].dataset.kind === 'cash';
            form.querySelectorAll('[data-cash-change]').forEach(details=>details.hidden=!cash||collect?.value==='0');
            for (const name of ['money__tendered', 'checkout[money__tendered]']) toggleField(form, name, cash);
            for (const name of ['external_reference', 'checkout[external_reference]']) {
                toggleField(form, name, !cash);
                const input = form.querySelector(`[name="${name}"]`);
                if (input) input.required = !cash && !input.disabled && method.selectedOptions[0].dataset.reference === '1';
            }
        }
        form.querySelectorAll('[data-cash-warning]').forEach(warning=>warning.hidden=method?.selectedOptions[0]?.dataset.kind!=='cash' || collect?.value==='0' || pay?.value==='0');
        form.querySelectorAll('[data-checkout-cash]').forEach(section=>{
            const show=method?.selectedOptions[0]?.dataset.kind==='cash' && collect?.value!=='0' && pay?.value!=='0' && form.dataset.zeroTotal!=='1';
            section.hidden=!show;
            section.querySelectorAll('input,select').forEach(input=>{
                input.disabled=!show;input.required=show;
                const field=input.closest('.cq-field');if(field)field.hidden=!show;
            });
        });
        if (collect?.value==='1')toggleField(form,'checkout[money__amount]',false);
        if (collect?.value==='0') form.querySelectorAll('[name^="checkout["]').forEach(input=>input.closest('.cq-field').hidden=true);
        syncEntry(form);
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
            if(serviceLines)serviceLines.querySelectorAll('[data-remove-service-line]').forEach(button=>button.hidden=serviceLines.children.length===1);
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
                    if (!input.name) return;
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
                if (select.options.length <= 8 || select.dataset.searchReady || (form.dataset.entryWorkspace && /lines\[/.test(select.name))) return;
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
            if(form.dataset.entryWorkspace&&form.dataset.restored)entryRows(form).forEach(row=>{if(!entrySelect(row).value)row.dataset.manual='1';});
            initializeEntry(form);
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
            const purchase=document.querySelector('form[data-operation="quick-purchase"],form[data-operation="purchase"]');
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
    const saveInlineCash = async form => {
        form.dataset.submitting='1';form.setAttribute('aria-busy','true');
        form.querySelectorAll('button[type="submit"]').forEach(button=>button.disabled=true);
        let notice=form.querySelector('[data-inline-cash-result]');
        if(!notice){notice=document.createElement('p');notice.dataset.inlineCashResult='1';notice.setAttribute('role','status');form.prepend(notice);}
        try {
            const response=await fetch(form.action,{method:'POST',headers:{Accept:'application/json'},body:new FormData(form)});
            const result=await response.json();
            if(!response.ok)throw new Error(Object.values(result.errors||{}).flat().join(' ')||result.message);
            document.querySelectorAll('[data-cash-warning]').forEach(warning=>warning.remove());
            const container=form.closest('[data-inline-cash-container]');
            container.open=false;container.querySelector('summary').textContent=form.dataset.savedLabel;
            form.replaceChildren(notice);notice.className='cq-notice';notice.textContent=result.message;
        } catch(problem) {notice.className='cq-errors';notice.textContent=problem.message;}
        finally {delete form.dataset.submitting;form.removeAttribute('aria-busy');form.querySelectorAll('button[type="submit"]').forEach(button=>button.disabled=false);}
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
        if(form.hasAttribute('data-inline-cash')) { event.preventDefault();saveInlineCash(form);return; }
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
        const choice=event.target.closest('[data-choice-value]');
        if(choice){const group=choice.closest('[data-entry-choice-group]'),select=group.closest('form').querySelector(`[name="${group.dataset.entryChoiceGroup}"]`);select.value=choice.dataset.choiceValue;select.dispatchEvent(new Event('change',{bubbles:true}));}
        const more=event.target.closest('[data-catalog-more]');
        if(more){const form=more.closest('form');form.cqCatalogLimit+=12;renderCatalog(form);syncEntry(form);}
        const customService=event.target.closest('[data-add-custom-service]');
        if(customService){
            const form=customService.closest('form');
            let row=entryRows(form).find(row=>!entrySelect(row).value);
            if(!row){window.cqAddLine();row=entryRows(form).at(-1);}
            entrySelect(row).value='other';entrySelect(row).dispatchEvent(new Event('change',{bubbles:true}));
            row.querySelector('[name$="[custom_name]"]').focus();return;
        }
        const tile=event.target.closest('[data-catalog-item]');
        if(tile){
            const form=tile.closest('form'),rows=entryRows(form),stock=form.dataset.entryWorkspace!=='service';
            let row=rows.find(row=>entrySelect(row).value===tile.dataset.catalogItem);
            if(row&&stock){const quantity=row.querySelector('[name$="[quantity]"]'),value=parseUnits(quantity.value,3);quantity.value=decimalAmount((value??0n)+1000n,3).replace(/\.?0+$/,'');}
            if(!row){row=rows.find(row=>!entrySelect(row).value);if(!row){if(stock)form.querySelector('[data-add-stock-line]').click();else window.cqAddLine();row=entryRows(form).at(-1);}entrySelect(row).value=tile.dataset.catalogItem;}
            delete row.dataset.manual;row.hidden=false;entrySelect(row).dispatchEvent(new Event('change',{bubbles:true}));
            row.classList.remove('cq-row-added');void row.offsetWidth;row.classList.add('cq-row-added');
            if(stock&&form.dataset.entryWorkspace==='purchase')row.querySelector('[name$="[money__unit_price]"]').focus({preventScroll:true});
        }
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
            if(container && container.children.length===1 && serviceRemove.closest('[data-entry-workspace]')){const row=serviceRemove.closest('[data-line]');entrySelect(row).value='';delete row.dataset.manual;delete row.dataset.selected;row.querySelectorAll('input:not([type=hidden])').forEach(input=>input.value='');syncChoices(container.closest('form'));}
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
            delete row.dataset.summaryValue;row.dataset.manual='1';row.hidden=false;
            container.insertBefore(row,stockAdd);
            container.querySelectorAll('[data-stock-line]').forEach((line,index)=>line.querySelectorAll('[name]').forEach(el=>el.name=el.name.replace(/lines\[\d+\]/,'lines['+index+']')));
            document.dispatchEvent(new Event('cqms:forms-updated'));
        }
        const stockRemove=event.target.closest('[data-remove-stock-line]');
        if(stockRemove){const container=stockRemove.closest('[data-stock-lines]'),form=container.closest('form');if(container.querySelectorAll('[data-stock-line]').length>1){stockRemove.closest('[data-stock-line]').remove();container.querySelectorAll('[data-stock-line]').forEach((line,index)=>line.querySelectorAll('[name]').forEach(el=>el.name=el.name.replace(/lines\[\d+\]/,'lines['+index+']')));}else if(form.dataset.entryWorkspace){const row=stockRemove.closest('[data-stock-line]');entrySelect(row).value='';delete row.dataset.manual;delete row.dataset.selected;row.querySelectorAll('input').forEach(input=>input.value=input.name.endsWith('[quantity]')?'1':'');}syncChoices(form);}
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
