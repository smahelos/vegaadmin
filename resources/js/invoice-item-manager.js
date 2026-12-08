// Invoice Item Manager
// This class manages the invoice items in the invoice form.
// It handles adding, removing, and updating items, as well as calculating totals and updating JSON data.
// It also handles the display of the total amount and the currency selection.

// A decimal string as a BigInt in units of 10^-digits; the server rejects more digits, so they are cut here
function scaled(value, digits) {
    const [whole, fraction = ''] = String(value).trim().replace(',', '.').split('.');
    if (!/^\d*$/.test(whole) || !/^\d*$/.test(fraction)) {
        return 0n;
    }

    return BigInt((whole || '0') + fraction.padEnd(digits, '0').slice(0, digits));
}

// Non-negative integer division rounded half up
function roundHalfUp(value, divisor) {
    return (value * 2n + divisor) / (2n * divisor);
}

// The line base in cents: price (2 decimals) x quantity (3 decimals), rounded once
function lineBaseCents(price, quantity) {
    return roundHalfUp(scaled(price, 2) * scaled(quantity, 3), 1000n);
}

// The server's InvoiceTotals: per rate the unrounded sum of price x quantity; its base and VAT rounded to cents once
function vatSummary(lines) {
    const bases = new Map();
    lines.forEach(({ price, quantity, rate }) => {
        const rateKey = scaled(rate, 2);
        bases.set(rateKey, (bases.get(rateKey) ?? 0n) + scaled(price, 2) * scaled(quantity, 3));
    });

    return [...bases.entries()]
        .sort(([a], [b]) => (a < b ? 1 : -1))
        .map(([rate, base]) => ({
            rate: Number(rate) / 100,
            base: roundHalfUp(base, 1000n),
            vat: roundHalfUp(base * rate, 10000000n),
        }));
}

export default class InvoiceItemManager {
    constructor() {
        this.itemsContainer = null;
        this.addButton = null;
        this.itemTemplate = null;
        this.jsonInput = null;
        this.paymentAmountInput = null;
        this.taxAmountInput = null;
        this.paymentWithoutTaxAmountInput = null;
        this.totalDisplay = null;
        this.totalTaxDisplay = null;
        this.totalWithoutTaxDisplay = null;
        this.currencySelect = null;
        this.productModal = null;
        this.activeItemRow = null;
        this.invoiceProductsInput = null;
        console.log('InvoiceItemManager initialized');
    }

    init() {
        // References to container elements and buttons
        this.itemsContainer = document.getElementById('invoice-items-list');
        this.addButton = document.getElementById('add-invoice-item');
        this.itemTemplate = document.querySelector('.invoice-item-template').innerHTML;
        this.jsonInput = document.getElementById('invoice-products');
        this.paymentAmountInput = document.getElementById('total');
        this.taxAmountInput = document.getElementById('tax_amount');
        this.paymentWithoutTaxAmountInput = document.getElementById('payment_without_tax_amount');
        this.totalDisplay = document.getElementById('invoice-items-total');
        this.totalTaxDisplay = document.getElementById('invoice-items-total-tax');
        this.totalWithoutTaxDisplay = document.getElementById('invoice-items-total-without-tax');
        this.currencySelect = document.getElementById('currency');
        this.productModal = document.getElementById('product-selection-modal');
        this.invoiceProductsInput = document.getElementById('invoice-products');

        if (!this.itemsContainer || !this.addButton || !this.itemTemplate) {
            console.warn('Some invoice item elements not found. Invoice items functionality might be limited.');
            return;
        }

        // Event listeners
        this.addButton.addEventListener('click', () => this.addItem());

        // Event delegation for buttons and value changes
        this.itemsContainer.addEventListener('click', this.handleItemButtonClicks.bind(this));
        this.itemsContainer.addEventListener('input', this.handleItemInputChanges.bind(this));
        // Special handling for price field blur to ensure value is preserved
        this.itemsContainer.addEventListener('blur', (e) => {
            if (e.target.classList.contains('item-price')) {
                this.handlePriceFieldBlur(e);
            }
        }, true);
        this.itemsContainer.addEventListener('change', this.handleItemSelectChanges.bind(this));

        // The supplier's VAT payer flag: the guest's checkbox, or the selected business rendered by Livewire
        document.addEventListener('change', (e) => {
            if (e.target.id === 'supplier-vat-payer') {
                this.updateJsonData();
                this.updateTotalAmount();
            }
        });
        const watchVatPayer = () => {
            ['morph.added', 'morph.updated', 'morph.removed'].forEach((hook) => {
                window.Livewire.hook(hook, ({ el }) => {
                    if (el.id === 'supplier-vat-payer') {
                        this.updateJsonData();
                        this.updateTotalAmount();
                        this.applySupplierDefaults(el);
                    }
                });
            });
        };
        this.supplierId = document.getElementById('supplier-vat-payer')?.dataset.businessId;
        // The editor starts after Livewire, so its init events have usually passed already
        if (window.Livewire) {
            watchVatPayer();
        } else {
            document.addEventListener('livewire:init', watchVatPayer);
        }

        // Listeners for currency selection
        if (this.currencySelect) {
            this.currencySelect.addEventListener('change', () => this.updateTotalAmount());
        }

        // Initialize product selection modal
        this.initializeProductSelectionModal();

        // Loading existing data
        this.loadExistingData();

        // Add the first item if none exists
        if (this.itemsContainer.children.length === 0) {
            this.addItem();
        }
    }

    initializeProductSelectionModal() {
        if (!this.productModal) {
            console.log('Product modal not found');
            return;
        }
        console.log('Initializing product selection modal');

        // Close button handler
        const closeButtons = this.productModal.querySelectorAll('.close-modal');
        closeButtons.forEach(button => {
            button.addEventListener('click', () => {
                this.closeProductModal();
            });
        });

        // Multiple event listeners to ensure we catch the event regardless of how it's dispatched

        // 1. Standard Livewire 3 event listener
        document.addEventListener('livewire:initialized', () => {
            console.log('Livewire initialized, setting up event listeners');
        });

        // 2. Direct event listener on window (this should catch our manual dispatch)
        window.addEventListener('product-selected', (event) => {
            // Check if modal exists (only for logged in users)
            this.productModal = document.getElementById('product-selection-modal');

            if (!this.productModal) {
                console.log('Product selection modal not found - user is not logged in or modal is missing');
                return;
            }

            try {
                let productData = null;

                if (event.detail && event.detail.productData) {
                    productData = event.detail.productData;
                    console.log('Found product data in event.detail.productData:', productData);
                } else if (event.detail) {
                    productData = event.detail;
                    console.log('Found product data directly in event.detail:', productData);
                }

                if (productData && (productData.id || productData.name)) {
                    console.log('Valid product data found, processing selection...');
                    this.handleProductSelection(productData);
                    this.closeProductModal();
                } else {
                    console.error('Invalid product data structure:', event.detail);
                }
            } catch (error) {
                console.error('Error processing product selection:', error);
            }
        });

        // 3. Direct document event listener (fallback)
        document.addEventListener('product-selected', (event) => {
            console.log('Product selected event captured on document:', event);
            // Same processing logic as above
            try {
                let productData = null;

                if (event.detail && event.detail.productData) {
                    productData = event.detail.productData;
                    console.log('Found product data in event.detail.productData:', productData);
                } else if (event.detail) {
                    productData = event.detail;
                    console.log('Found product data directly in event.detail:', productData);
                }

                if (productData && (productData.id || productData.name)) {
                    console.log('Valid product data found, processing selection...');
                    this.handleProductSelection(productData);
                    this.closeProductModal();
                } else {
                    console.error('Invalid product data structure:', event.detail);
                }
            } catch (error) {
                console.error('Error processing product selection from document event:', error);
            }
        });

        // Close modal on outside click
        this.productModal.addEventListener('click', (e) => {
            if (e.target === this.productModal) {
                this.closeProductModal();
            }
        });
    }

    handleItemButtonClicks(e) {
        // Removing item
        if (e.target.classList.contains('remove-item') || e.target.parentElement.classList.contains('remove-item')) {
            const itemElement = e.target.closest('.invoice-item');
            if (itemElement) {
                itemElement.remove();
                this.updateJsonData();
                this.updateTotalAmount();
            }
        }

        // Duplicating item
        if (e.target.classList.contains('duplicate-item') || e.target.parentElement.classList.contains('duplicate-item')) {
            const itemElement = e.target.closest('.invoice-item');
            if (itemElement) {
                const nameValue = itemElement.querySelector('.item-name').value;
                const quantityValue = itemElement.querySelector('.item-quantity').value;
                const unitValue = itemElement.querySelector('.item-unit').value;
                const priceValue = itemElement.querySelector('.item-price').value;
                const currencyValue = itemElement.querySelector('.item-currency').value;
                const taxValue = itemElement.querySelector('.item-tax').value;
                const productId = itemElement.dataset.productId || null;

                this.addItem(nameValue, quantityValue, unitValue, priceValue, taxValue, productId, currencyValue);
            }
        }

        // Product selection button handling - FIXED IMPLEMENTATION
        if ((e.target.classList.contains('select-product') || e.target.parentElement.classList.contains('select-product')) && this.productModal) {
            const itemElement = e.target.closest('.invoice-item');
            if (itemElement) {
                console.log('Product selection button clicked for row:', itemElement);

                // Store reference to the active row before opening modal
                this.activeItemRow = itemElement;

                // Mark the row as active with a visual indicator
                const allRows = this.itemsContainer.querySelectorAll('.invoice-item');
                allRows.forEach(row => row.classList.remove('bg-blue-50'));
                itemElement.classList.add('bg-blue-50');

                this.openProductModal();
            } else {
                console.error('Could not find invoice-item parent for the clicked button');
            }
        }
    }

    handleItemInputChanges(e) {
        console.log(`Item input change - type: ${e.type}, target class: ${e.target.className}`, e.target.value);

        const itemElement = e.target.closest('.invoice-item');
        if (!itemElement) return;

        if (e.target.classList.contains('item-quantity') ||
            e.target.classList.contains('item-price') ||
            e.target.classList.contains('item-tax')) {

            // Special handling for item-price field
            if (e.target.classList.contains('item-price')) {
                const currentValue = e.target.value.trim();
                if (currentValue) {
                    // Save the value to the row's data attribute
                    itemElement.dataset.lastPrice = currentValue;

                    // Immediately update the total invoice amount
                    // This is especially important for the first row
                    setTimeout(() => this.updateTotalAmount(), 0);
                }
                console.log('Price field changed, value:', currentValue);
            }

            // Recalculate price and update JSON data
            this.calculateItemPrice(itemElement);
            this.updateJsonData();
            this.updateTotalAmount();
        } else {
            this.updateJsonData();
        }
    }

    // Upravená metoda handlePriceFieldBlur
    handlePriceFieldBlur(e) {
        const priceField = e.target;
        const itemRow = priceField.closest('.invoice-item');

        if (!itemRow) return;

        // Get the current value of the price field
        const currentValue = priceField.value.trim();

        console.log('Price field blur detected:', {
            field: priceField,
            value: currentValue,
            row: itemRow
        });

        // Prevent default blur behavior to avoid validation triggering
        e.preventDefault();
        e.stopImmediatePropagation();

        // If the field has a value, ensure it remains and calculations update
        if (currentValue) {
            // Store the value for identification
            itemRow.dataset.lastPrice = currentValue;

            // Ensure the value is properly set in the field
            priceField.value = currentValue;

            // Calculate item price and update JSON
            this.calculateItemPrice(itemRow);
            this.updateJsonData();
            this.updateTotalAmount();
        }
    }

    calculateTotalFromItems() {
        let total = 0;

        // Check all invoice items and sum their prices
        const items = document.querySelectorAll('.invoice-item');
        items.forEach(item => {
            const priceField = item.querySelector('.item-price');
            const quantityField = item.querySelector('.item-quantity');

            if (priceField && priceField.value && quantityField && quantityField.value) {
                const price = parseFloat(priceField.value.trim().replace(/,/g, '.')) || 0;
                const quantity = parseFloat(quantityField.value.trim().replace(/,/g, '.')) || 0;
                // Add item price to total amount
                total += price * quantity;
            }
        });

        return total;
    }

    handleItemSelectChanges(e) {
        const itemRow = e.target.closest('.invoice-item');
        if (!itemRow) {
            console.error('Could not find parent invoice-item for select change event');
            return;
        }

        if (e.target.classList.contains('item-tax')) {
            console.log('Tax value changed, recalculating price');
            this.calculateItemPrice(itemRow);
            this.updateJsonData();
            this.updateTotalAmount();
        } else if (e.target.classList.contains('item-currency')) {
            console.log('Currency value changed', e.target.value);

            // Get the previous and new currency
            const previousCurrency = itemRow.dataset.currentCurrency || 'CZK';
            const newCurrency = e.target.value;

            console.log(`Currency changed from ${previousCurrency} to ${newCurrency}`);

            // If currency manager is available, let it handle the currency change
            if (window.currencyManager) {
                console.log('Using CurrencyManager for conversion');

                // Store information about the change that's about to happen
                itemRow.dataset.previousCurrency = previousCurrency;
                itemRow.dataset.newCurrency = newCurrency;
                itemRow.dataset.conversionRequested = 'true';

                // CurrencyManager will handle the conversion
            } else {
                console.log('No CurrencyManager available, using basic recalculation');
                // Force a fresh calculation using the current DOM state
                setTimeout(() => {
                    const freshItemRow = e.target.closest('.invoice-item');
                    this.calculateItemPrice(freshItemRow);
                    this.updateJsonData();
                    this.updateTotalAmount();
                }, 0);
            }
        } else {
            console.log('Other select field changed, updating JSON data');
            this.updateJsonData();
        }
    }

    // Add a new item to the invoice
    addItem(name = '', quantity = '1', unit = 'pieces', price = '0', tax = '0', productId = null, currency = null) {
        const itemWrapper = document.createElement('div');
        itemWrapper.innerHTML = this.itemTemplate;
        const itemElement = itemWrapper.firstElementChild;

        // Set values if provided
        if (name) itemElement.querySelector('.item-name').value = name;
        if (quantity) itemElement.querySelector('.item-quantity').value = quantity;
        if (unit) itemElement.querySelector('.item-unit').value = unit;
        if (price) itemElement.querySelector('.item-price').value = price;

        // Save product_id if provided
        if (productId) {
            itemElement.dataset.productId = productId;
        }

        // Set currency if provided or use the payment currency
        const currencySelect = itemElement.querySelector('.item-currency');
        if (currencySelect) {
            const currencyToUse = currency || (this.currencySelect ? this.currencySelect.value : 'CZK');

            // Find option with value currency and set it as selected
            for (let i = 0; i < currencySelect.options.length; i++) {
                if (currencySelect.options[i].value === currencyToUse) {
                    currencySelect.selectedIndex = i;
                    break;
                }
            }

            // Store the current currency in data attribute
            itemElement.dataset.currentCurrency = currencyToUse;
        }

        // Store the current price in data attribute
        itemElement.dataset.currentPrice = price;

        if (tax) {
            const taxSelect = itemElement.querySelector('.item-tax');
            // Find option with value tax and set it as selected
            for (let i = 0; i < taxSelect.options.length; i++) {
                if (taxSelect.options[i].value === tax) {
                    taxSelect.selectedIndex = i;
                    break;
                }
            }
        }

        this.itemsContainer.appendChild(itemElement);
        this.calculateItemPrice(itemElement);
        this.updateJsonData();
        this.updateTotalAmount();
    }

    // Without the flag (no business selected yet) the rates stay editable
    // A newly picked supplier brings its document language and currency; a value chosen by hand stays until then
    applySupplierDefaults(flag) {
        const businessId = flag.dataset.businessId;
        if (businessId === this.supplierId) {
            return;
        }
        this.supplierId = businessId;
        const languageSelect = document.getElementById('language');
        if (languageSelect && flag.dataset.documentLanguage) {
            languageSelect.value = flag.dataset.documentLanguage;
        }
        const currency = flag.dataset.currency;
        // A running conversion locks the currency select, and the pick respects the lock like a manual change
        if (this.currencySelect && !this.currencySelect.disabled && currency && this.currencySelect.value !== currency) {
            this.currencySelect.value = currency;
            // The currency manager asks before converting priced items, and puts the old currency back on a refusal
            this.currencySelect.dispatchEvent(new Event('change'));
        }
    }

    vatPayer() {
        const flag = document.getElementById('supplier-vat-payer');

        return flag ? flag.checked : true;
    }

    // A non-payer states no VAT: the rate column is hidden, the base is labelled as the total and every line has rate 0
    applyVatPayer() {
        const vatPayer = this.vatPayer();
        document.querySelectorAll('#invoice-items-container .vat-rate-column').forEach((column) => {
            column.hidden = !vatPayer;
        });
        document.querySelectorAll('#invoice-items-container .non-payer-column').forEach((column) => {
            column.hidden = vatPayer;
        });
        // On desktop the name takes the width of the hidden rate column
        document.querySelectorAll('#invoice-items-container .item-name-column').forEach((column) => {
            column.classList.toggle('lg:col-span-9', !vatPayer);
        });
        // Below desktop the total fills the rest of the row the rate column left empty
        document.querySelectorAll('#invoice-items-container .item-total-column').forEach((column) => {
            column.classList.toggle('col-span-2', vatPayer);
            column.classList.toggle('col-span-4', !vatPayer);
            column.classList.toggle('md:col-span-4', vatPayer);
            column.classList.toggle('md:col-span-7', !vatPayer);
        });
        // The rates a payer entered come back when the flag returns
        this.itemsContainer.querySelectorAll('.item-tax').forEach((select) => {
            if (!vatPayer) {
                // A rate set while hidden (a catalog product) is the one restored for a payer
                if (select.dataset.payerRate === undefined || select.value !== '0') {
                    select.dataset.payerRate = select.value;
                }
                select.value = '0';
            } else if (select.dataset.payerRate !== undefined) {
                select.value = select.dataset.payerRate;
                delete select.dataset.payerRate;
            }
        });

        return vatPayer;
    }

    // Calculate total item price
    calculateItemPrice(itemElement) {
        // Ensure we have the actual DOM element, not a cached reference
        if (!itemElement || !itemElement.querySelector) {
            console.error('Invalid item element provided to calculateItemPrice:', itemElement);
            return;
        }

        // Force access current DOM values instead of potentially stale data
        const quantityInput = itemElement.querySelector('.item-quantity');
        const priceInput = itemElement.querySelector('.item-price');
        const taxRateSelect = itemElement.querySelector('.item-tax');
        const priceCompleteInput = itemElement.querySelector('.item-price-complete');
        const currencySelect = itemElement.querySelector('.item-currency');

        // Verify all required elements are found
        if (!quantityInput || !priceInput || !taxRateSelect || !priceCompleteInput || !currencySelect) {
            console.error('Required elements not found in item element:', {
                quantityInput,
                priceInput,
                taxRateSelect,
                priceCompleteInput,
                currencySelect
            });
            return;
        }

        // Get current values directly from DOM
        const quantity = parseFloat(quantityInput.value) || 0;
        const price = parseFloat(priceInput.value) || 0;
        const taxRate = parseFloat(taxRateSelect.value) || 0;
        const currency = currencySelect.value;

        // Store the current currency and price in data attributes for future reference
        itemElement.dataset.currentCurrency = currency;
        itemElement.dataset.currentPrice = price;

        console.log('Calculating item price with values:', {
            quantity,
            price,
            taxRate,
            currency,
            itemElement: itemElement.outerHTML.slice(0, 100) + '...' // Log partial HTML for debugging
        });

        // The line shows its base; VAT is computed by rate for the whole invoice
        const baseCents = lineBaseCents(priceInput.value, quantityInput.value);
        priceCompleteInput.value = this.formatNumber(Number(baseCents) / 100);
    }

    // Update total invoice amount
    updateTotalAmount() {
        const vatPayer = this.applyVatPayer();
        const lines = [];
        let hasNonZeroPrices = false;

        this.itemsContainer.querySelectorAll('.invoice-item').forEach(itemElement => {
            const price = itemElement.querySelector('.item-price').value;
            lines.push({
                price,
                quantity: itemElement.querySelector('.item-quantity').value,
                rate: itemElement.querySelector('.item-tax').value,
            });
            if (parseFloat(price) > 0) {
                hasNonZeroPrices = true;
            }
        });

        const summary = vatSummary(lines);
        const subtotalCents = summary.reduce((sum, vatLine) => sum + vatLine.base, 0n);
        const taxCents = summary.reduce((sum, vatLine) => sum + vatLine.vat, 0n);
        const roundedTotalWithoutTax = Number(subtotalCents) / 100;
        const roundedTotalTax = Number(taxCents) / 100;
        const roundedTotal = Number(subtotalCents + taxCents) / 100;
        this.renderVatSummary(vatPayer ? summary : []);
        const vatTotals = document.getElementById('invoice-vat-totals');
        if (vatTotals) {
            vatTotals.hidden = !vatPayer;
        }

        // The invoice amount is always the sum of the items; the server computes it again
        if (this.paymentAmountInput) {
            this.paymentAmountInput.value = roundedTotal;
            this.paymentAmountInput.readOnly = true;
            this.paymentAmountInput.classList.add('bg-[#FDFDFC]', 'bg-gray-200', 'text-gray-500');
        }

        // Set readonly for total tax invoice amount if there are items with non-zero price
        if (this.taxAmountInput) {
            if (hasNonZeroPrices) {
                this.taxAmountInput.value = roundedTotal;
                this.taxAmountInput.readOnly = true;
                this.taxAmountInput.classList.add('bg-[#FDFDFC]', 'bg-gray-200', 'text-gray-500');
            } else {
                this.taxAmountInput.readOnly = false;
                this.taxAmountInput.classList.remove('bg-[#FDFDFC]', 'bg-gray-200', 'text-gray-500');
            }
        }

        // Set readonly for total tax invoice amount if there are items with non-zero price
        if (this.paymentWithoutTaxAmountInput) {
            if (hasNonZeroPrices) {
                this.paymentWithoutTaxAmountInput.value = roundedTotal;
                this.paymentWithoutTaxAmountInput.readOnly = true;
                this.paymentWithoutTaxAmountInput.classList.add('bg-[#FDFDFC]', 'bg-gray-200', 'text-gray-500');
            } else {
                this.paymentWithoutTaxAmountInput.readOnly = false;
                this.paymentWithoutTaxAmountInput.classList.remove('bg-[#FDFDFC]', 'bg-gray-200', 'text-gray-500');
            }
        }

        // Update displayed total amount
        this.updateTotalDisplay(roundedTotal);

        // Update displayed tax total amount
        this.updateTaxTotalDisplay(roundedTotalTax);

        // Update displayed total without tax amount
        this.updateTotalWithoutTaxDisplay(roundedTotalWithoutTax);
    }

    // Update total display
    updateTotalDisplay(total = null) {
        if (total === null && this.paymentAmountInput) {
            total = parseFloat(this.paymentAmountInput.value) || 0;
        }

        const formattedTotal = this.formatNumber(total);
        const currency = this.currencySelect ? this.currencySelect.value : 'CZK';

        if (this.totalDisplay) {
            this.totalDisplay.textContent = `${formattedTotal} ${currency}`;
        }
    }

    // Update total display
    updateTaxTotalDisplay(taxTotal = null) {
        if (taxTotal === null && this.taxAmountInput) {
            taxTotal = parseFloat(this.taxAmountInput.value) || 0;
        }

        const formattedTaxTotal = this.formatNumber(taxTotal);
        const currency = this.currencySelect ? this.currencySelect.value : 'CZK';

        if (this.totalTaxDisplay) {
            this.totalTaxDisplay.textContent = `${formattedTaxTotal} ${currency}`;
        }
    }

    // Update total display
    updateTotalWithoutTaxDisplay(noTaxTotal = null) {
        if (noTaxTotal === null && this.paymentWithoutTaxAmountInput) {
            noTaxTotal = parseFloat(this.paymentWithoutTaxAmountInput.value) || 0;
        }

        const formattedNoTaxTotal = this.formatNumber(noTaxTotal);
        const currency = this.currencySelect ? this.currencySelect.value : 'CZK';

        if (this.totalWithoutTaxDisplay) {
            this.totalWithoutTaxDisplay.textContent = `${formattedNoTaxTotal} ${currency}`;
        }
    }

    // Rows of the summary by rate, as the PDF prints it
    renderVatSummary(summary) {
        const wrapper = document.getElementById('invoice-vat-summary');
        const rows = document.getElementById('invoice-vat-summary-rows');
        if (!wrapper || !rows) {
            return;
        }

        const currency = this.currencySelect ? this.currencySelect.value : 'CZK';
        rows.replaceChildren(...summary.map((vatLine) => {
            const row = document.createElement('tr');
            [
                `${vatLine.rate.toLocaleString(document.documentElement.lang)} %`,
                `${this.formatNumber(Number(vatLine.base) / 100)} ${currency}`,
                `${this.formatNumber(Number(vatLine.vat) / 100)} ${currency}`,
                `${this.formatNumber(Number(vatLine.base + vatLine.vat) / 100)} ${currency}`,
            ].forEach((text, index) => {
                const cell = document.createElement('td');
                cell.textContent = text;
                cell.className = index === 0 ? 'py-1 pr-4' : 'py-1 pl-4 text-right';
                row.appendChild(cell);
            });

            return row;
        }));
        wrapper.hidden = summary.length === 0;
    }

    // Format number for display
    formatNumber(number) {
        return number.toLocaleString(document.documentElement.lang, {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    // Update JSON data
    updateJsonData() {
        if (!this.jsonInput) return;
        this.applyVatPayer();

        const items = [];
        const itemElements = this.itemsContainer.querySelectorAll('.invoice-item');

        itemElements.forEach(itemElement => {
            const name = itemElement.querySelector('.item-name').value.trim();
            const quantity = itemElement.querySelector('.item-quantity').value.trim();
            const unit = itemElement.querySelector('.item-unit').value.trim();
            const price = itemElement.querySelector('.item-price').value.trim();
            const currency = itemElement.querySelector('.item-currency').value.trim();
            const taxRate = itemElement.querySelector('.item-tax').value.trim();

            // Add product_id only if available
            const productId = itemElement.dataset.productId || null;

            if (name || quantity || price) {
                const item = {
                    name,
                    quantity,
                    unit,
                    price,
                    currency,
                    tax_rate: taxRate,
                };

                // Add product ID if available
                if (productId) {
                    item.product_id = productId;
                }

                items.push(item);
            }
        });

        const jsonData = {
            items,
        };

        this.jsonInput.value = JSON.stringify(jsonData);

        if (this.invoiceProductsInput) {
            this.invoiceProductsInput.value = JSON.stringify(items);
        }
    }

    // Load existing data
    loadExistingData(existingData = null) {
        try {
            let jsonData;

            if (existingData) {
                jsonData = existingData;
            } else if (window.existingInvoiceData && window.existingInvoiceData.length > 0) {
                // use existingInvoiceData from global variable
                jsonData = { items: window.existingInvoiceData };
            } else if (this.jsonInput && this.jsonInput.value) {
                try {
                    // Try parsing as JSON if it's a string
                    if (typeof this.jsonInput.value === 'string') {
                        jsonData = JSON.parse(this.jsonInput.value);
                    } else {
                        jsonData = this.jsonInput.value;
                    }
                } catch (e) {
                    console.error('Error parsing JSON from input:', e);
                    jsonData = null;
                }
            }

            // Check if item data exists
            if (jsonData && jsonData.items && Array.isArray(jsonData.items)) {
                // Clear existing items
                this.itemsContainer.innerHTML = '';

                // Add items from JSON
                jsonData.items.forEach(item => {
                    // Check if this is a custom product or a regular product
                    const isCustomProduct = item.is_custom_product || !item.product_id;

                    // Determine product name based on structure
                    let productName = '';
                    if (isCustomProduct) {
                        // For custom products, use the name directly from the item
                        productName = item.name || '';
                    } else {
                        // For regular products, check if product object exists
                        if (item.product && item.product.name) {
                            productName = item.product.name;
                        } else {
                            // Fallback to item name if product object structure is missing
                            productName = item.name || '';
                        }
                    }

                    this.addItem(
                        productName,
                        item.quantity || '1',
                        item.unit || 'pieces',
                        item.price || '0',
                        item.tax_rate || '0',
                        isCustomProduct ? null : (item.product_id || null),
                        item.currency || 'CZK'
                    );
                });

                // Update total amount
                this.updateTotalAmount();
            } else {
                // Add at least one empty item
                this.addItem();
            }

            // Update JSON data
            this.updateJsonData();

        } catch (error) {
            console.error('Error loading existing data:', error);
            // Add at least one empty item
            this.addItem();
        }
    }

    // Open product selection modal
    openProductModal() {
        if (!this.productModal) {
            console.error('Product modal not found in DOM');
            return;
        }

        // Debug check if active row is set
        if (!this.activeItemRow) {
            console.warn('Opening product modal but no active row is set');
        } else {
            console.log('Opening product modal with active row:', this.activeItemRow);
        }

        // Store a reference to the active row in the modal element itself as a fallback
        if (this.activeItemRow) {
            this.productModal.dataset.activeRowIndex = Array.from(
                this.itemsContainer.querySelectorAll('.invoice-item')
            ).indexOf(this.activeItemRow);
        }

        // Get IDs of already selected products
        const selectedProductIds = this.getSelectedProductIds();
        console.log('Already selected product IDs:', selectedProductIds);

        // Dispatch event to notify Livewire component about already selected products
        // The picker offers only products in the invoice's currency
        const currency = this.currencySelect ? this.currencySelect.value : '';
        window.dispatchEvent(new CustomEvent('invoice-products-loaded', {
            detail: { selectedProductIds, currency }
        }));

        this.productModal.classList.remove('hidden');
        document.body.classList.add('overflow-hidden'); // Prevent scrolling
    }

    // Close product selection modal
    closeProductModal() {
        if (!this.productModal) return;

        this.productModal.classList.add('hidden');
        document.body.classList.remove('overflow-hidden'); // Enable scrolling

        // Remove the visual indicator from rows
        const allRows = this.itemsContainer.querySelectorAll('.invoice-item');
        allRows.forEach(row => row.classList.remove('bg-blue-50'));
    }

    logProductData(data) {
        console.group('Product Data Analysis');
        console.log('Raw product data:', data);

        // Check data structure
        console.log('Data structure:');
        console.log('- id:', typeof data.id, data.id);
        console.log('- name:', typeof data.name, data.name);
        console.log('- price:', typeof data.price, data.price);
        console.log('- tax_rate:', typeof data.tax_rate, data.tax_rate);
        console.log('- unit:', typeof data.unit, data.unit);
        console.log('- currency:', typeof data.currency, data.currency);

        // Check if active row exists
        console.log('Active row:', this.activeItemRow ? 'Found' : 'Missing');

        // Check form field existence
        if (this.activeItemRow) {
            const fields = {
                name: this.activeItemRow.querySelector('.item-name'),
                price: this.activeItemRow.querySelector('.item-price'),
                tax: this.activeItemRow.querySelector('.item-tax'),
                unit: this.activeItemRow.querySelector('.item-unit'),
                currency: this.activeItemRow.querySelector('.item-currency')
            };

            console.log('Form fields found:');
            for (const [fieldName, element] of Object.entries(fields)) {
                console.log(`- ${fieldName}: ${element ? 'Found' : 'Missing'}`);
            }
        }

        console.groupEnd();
    }

    // Handle product selection from modal
    async handleProductSelection(data) {
        try {
            this.logProductData(data);

            console.log('Updating fields with complete product data:', data);
            if (!this.activeItemRow) {
                console.error('No active row set for product selection');
                return;
            }

            // Set product ID in data attribute
            this.activeItemRow.dataset.productId = data.id;

            // Set product name
            const nameInput = this.activeItemRow.querySelector('.item-name');
            if (nameInput) {
                nameInput.value = data.name;
            }

            // Get current currency from the payment field
            const currentCurrency = document.getElementById('currency')?.value || 'CZK';

            // Get product's original currency and price
            const productCurrency = data.currency || 'CZK';
            const productPrice = parseFloat(data.price) || 0;

            // Set product price, converting if necessary
            const priceInput = this.activeItemRow.querySelector('.item-price');
            if (priceInput) {
                console.log('Currency conversion data:', {
                    productCurrency,
                    currentCurrency,
                    originalPrice: productPrice,
                    hasCurrencyManager: !!window.currencyManager,
                    needsConversion: productCurrency !== currentCurrency
                });

                // Check if we need to convert the price
                if (productCurrency !== currentCurrency && window.currencyManager) {
                    try {
                        // Use currency manager to convert the price
                        const convertedPrice = await window.currencyManager.convertAmount(
                            productPrice,
                            productCurrency,
                            currentCurrency
                        );

                        console.log(`Converting price from ${productPrice} ${productCurrency} to ${convertedPrice} ${currentCurrency}`);

                        // Ensure we have a valid number after conversion
                        if (convertedPrice && !isNaN(convertedPrice)) {
                            priceInput.value = convertedPrice;
                        } else {
                            console.warn('Conversion returned invalid value, using original price');
                            priceInput.value = productPrice;
                        }
                    } catch (error) {
                        console.error('Failed to convert product price:', error);
                        priceInput.value = productPrice;
                    }
                } else {
                    // No conversion needed
                    priceInput.value = productPrice;
                }
                // Store the current price value for debugging
                this.activeItemRow.dataset.currentPrice = priceInput.value;
                console.log('Final price set to:', priceInput.value);
            }

            // Set currency to match current invoice currency
            const currencySelect = this.activeItemRow.querySelector('.item-currency');
            if (currencySelect) {
                currencySelect.value = currentCurrency;

                // Important: Update the dataset to reflect the current currency
                this.activeItemRow.dataset.currentCurrency = currentCurrency;
            }

            // // Set other product fields if they exist in the data
            // if (data.tax !== undefined) {
            //     const taxSelect = this.activeItemRow.querySelector('.item-tax');
            //     if (taxSelect) taxSelect.value = data.tax;
            // }
            // Update tax rate field
            const taxField = this.activeItemRow.querySelector('.item-tax');
            if (taxField && data.tax_rate !== undefined && data.tax_rate !== null) {
                console.log('Setting tax rate:', data.tax_rate);
                const taxRate = parseFloat(data.tax_rate);

                // Find option with closest tax rate value
                const options = taxField.options;
                let bestMatch = 0;
                let minDiff = Number.MAX_VALUE;

                for (let i = 0; i < options.length; i++) {
                    const diff = Math.abs(parseFloat(options[i].value) - taxRate);
                    if (diff < minDiff) {
                        minDiff = diff;
                        bestMatch = i;
                    }
                }

                taxField.selectedIndex = bestMatch;
                console.log(`Set tax rate to option index ${bestMatch} with value ${options[bestMatch].value}`);
            }

            if (data.unit) {
                const unitInput = this.activeItemRow.querySelector('.item-unit');
                if (unitInput) unitInput.value = data.unit;
            }

            // Important: Explicitly delay calculations until after all fields are updated
            setTimeout(() => {
                // Recalculate the item price based on quantity and tax
                this.calculateItemPrice(this.activeItemRow);

                // Update the JSON data and total
                this.updateJsonData();
                this.updateTotalAmount();

                console.log('Completed product selection processing with recalculations');
            }, 50);

            // Recalculate the item price based on quantity and tax
            // this.calculateItemPrice(this.activeItemRow);

            // // Update the JSON data and total
            // this.updateJsonData();
            // this.updateTotalAmount();

            // // Close the modal
            // this.closeProductModal();
        } catch (error) {
            console.error('Error processing product selection:', error);
        } finally {
            // Always close the modal when done
            this.closeProductModal();
        }
    }

    // Přidejte tuto metodu do třídy InvoiceItemManager
    getSelectedProductIds() {
        const selectedIds = [];
        const itemElements = this.itemsContainer.querySelectorAll('.invoice-item');

        itemElements.forEach(itemElement => {
            const productId = itemElement.dataset.productId;
            if (productId) {
                selectedIds.push(parseInt(productId, 10));
            }
        });

        return selectedIds;
    }
}
