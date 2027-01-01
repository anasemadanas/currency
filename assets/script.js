// Client-side only: swap button + flag next to each currency select.
// Flags come from each <option data-flag>, so the currency list lives only in config.php.

const fromCurrency = document.getElementById("fromCurrency");
const toCurrency = document.getElementById("toCurrency");

const converterForm = document.querySelector(".converter-inputs");
const amountInput = document.getElementById("amount");
const currencyMinorUnits = converterForm ? JSON.parse(converterForm.dataset.currencyMinorUnits || "{}") : {};
function currencyDigits(code) {
    return Number.isInteger(currencyMinorUnits[code]) ? currencyMinorUnits[code] : null;
}
function updateAmountStep() {
    if (!amountInput || !fromCurrency) return;
    const digits = currencyDigits(fromCurrency.value);
    if (digits === null) return;
    amountInput.step = digits === 0 ? "1" : "0." + "0".repeat(digits - 1) + "1";
    amountInput.min = amountInput.step;
}
function formatMoney(value, code, locale) {
    const digits = currencyDigits(code);
    return new Intl.NumberFormat(locale, {
        minimumFractionDigits: digits === null ? 0 : digits,
        maximumFractionDigits: digits === null ? 6 : digits
    }).format(Number(value)) + " " + code;
}
if (converterForm) {
    converterForm.addEventListener("submit", async function (event) {
        event.preventDefault();
        const button = converterForm.querySelector(".convert-button");
        const originalButton = button ? button.innerHTML : "";
        const message = document.getElementById("converterMessage");
        const result = document.getElementById("conversionResult");
        message.hidden = true;
        result.hidden = true;
        if (button) {
            button.disabled = true;
            button.textContent = converterForm.dataset.loadingText;
        }
        converterForm.setAttribute("aria-busy", "true");

        try {
            const response = await fetch(converterForm.action, {
                method: "POST",
                body: new FormData(converterForm),
                headers: { "Accept": "application/json", "X-Requested-With": "XMLHttpRequest" },
                credentials: "same-origin"
            });
            let payload;
            try {
                payload = await response.json();
            } catch {
                throw new Error(converterForm.dataset.responseError);
            }
            if (!response.ok || !payload.ok) {
                throw new Error(payload.error?.message || converterForm.dataset.requestError);
            }

            const converted = payload.result;
            const locale = converterForm.dataset.locale === "ar" ? "ar" : "en";
            document.getElementById("resultOriginal").textContent =
                formatMoney(converted.amount, converted.from, locale);
            document.getElementById("resultConverted").textContent =
                formatMoney(converted.converted, converted.to, locale);
            document.getElementById("resultRate").textContent =
                converterForm.dataset.rateLabel + ": 1 " + converted.from + " = "
                + new Intl.NumberFormat(locale, { maximumSignificantDigits: 12 }).format(converted.rate)
                + " " + converted.to;
            document.getElementById("resultUpdated").textContent = converted.updated_at === null
                ? converterForm.dataset.timeUnavailable
                : "◷ " + new Intl.DateTimeFormat(locale, { dateStyle: "medium", timeStyle: "short" })
                    .format(new Date(converted.updated_at * 1000));
            document.getElementById("staleRateMessage").hidden = !converted.stale;
            result.hidden = false;
            document.dispatchEvent(new CustomEvent("currency-conversion-completed", {
                detail: { ownerKey: converterForm.dataset.historyOwnerKey || null, result: converted }
            }));
        } catch (error) {
            message.textContent = error instanceof TypeError
                ? converterForm.dataset.requestError
                : (error.message || converterForm.dataset.requestError);
            message.hidden = false;
        } finally {
            converterForm.removeAttribute("aria-busy");
            if (button) {
                button.disabled = false;
                button.innerHTML = originalButton;
            }
        }
    });
}
updateAmountStep();

function updateFlag(select) {
    const flag = select.selectedOptions[0].dataset.flag;
    document.getElementById(select.dataset.flagTarget).textContent = flag;
}

const swapButton = document.getElementById("swapButton");
if (swapButton && fromCurrency && toCurrency) {
    swapButton.addEventListener("click", function () {
        [fromCurrency.value, toCurrency.value] = [toCurrency.value, fromCurrency.value];
        updateFlag(fromCurrency);
        updateFlag(toCurrency);
        updateAmountStep();
    });
    fromCurrency.addEventListener("change", function () { updateFlag(fromCurrency); updateAmountStep(); });
    toCurrency.addEventListener("change", function () { updateFlag(toCurrency); });
}

const verifyEmailForm = document.getElementById("verifyEmailForm");
if (verifyEmailForm) {
    const tokenMatch = location.hash.match(/^#token=([a-f0-9]{64})$/i);
    if (tokenMatch) {
        document.getElementById("verificationToken").value = tokenMatch[1];
        document.getElementById("verificationMessage").textContent = verifyEmailForm.dataset.verifyingText;
        history.replaceState(null, "", location.pathname + location.search);
        verifyEmailForm.requestSubmit();
    } else if (location.hash) {
        history.replaceState(null, "", location.pathname + location.search);
    }
}

const billingButtons = document.querySelectorAll("[data-billing-interval]");
if (billingButtons.length) {
    const updateBillingInterval = function (interval) {
        billingButtons.forEach(function (button) {
            const selected = button.dataset.billingInterval === interval;
            button.classList.toggle("is-selected", selected);
            button.setAttribute("aria-pressed", selected ? "true" : "false");
        });

        document.querySelectorAll("[data-plan-price]").forEach(function (price) {
            price.textContent = price.dataset[interval + "Display"];
        });
        document.querySelectorAll("[data-plan-term]").forEach(function (term) {
            term.textContent = term.dataset[interval + "Term"];
        });
    };

    billingButtons.forEach(function (button) {
        button.addEventListener("click", function () {
            updateBillingInterval(button.dataset.billingInterval);
        });
    });
}
