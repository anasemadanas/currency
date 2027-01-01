function marketCurrencyFormatter(locale, value) {
    const absoluteValue = Math.abs(Number(value));
    const digits = absoluteValue >= 0.01
        ? 2
        : Math.min(12, Math.max(2, Math.ceil(-Math.log10(absoluteValue || 1)) + 2));
    return new Intl.NumberFormat(locale === "ar" ? "ar" : "en", {
        style: "currency",
        currency: "USD",
        minimumFractionDigits: 2,
        maximumFractionDigits: digits
    });
}

function marketFormatUsd(value, locale) {
    return marketCurrencyFormatter(locale, value).format(Number(value));
}

function marketFormatPrice(value, locale, currency) {
    const numericValue = Number(value);
    if (!Number.isFinite(numericValue)) {
        return "—";
    }
    const absoluteValue = Math.abs(numericValue);
    const digits = absoluteValue >= 0.01
        ? 2
        : Math.min(12, Math.max(2, Math.ceil(-Math.log10(absoluteValue || 1)) + 2));
    return new Intl.NumberFormat(locale === "ar" ? "ar" : "en", {
        style: "currency",
        currency: currency,
        currencyDisplay: "code",
        minimumFractionDigits: 2,
        maximumFractionDigits: digits
    }).format(numericValue);
}

function marketFormatGoldPrice(value, locale, currency) {
    const numericValue = Number(value);
    if (!Number.isFinite(numericValue)) {
        return "—";
    }
    const absoluteValue = Math.abs(numericValue);
    const digits = absoluteValue >= 0.01
        ? 2
        : Math.min(12, Math.max(2, Math.ceil(-Math.log10(absoluteValue || 1)) + 2));
    let formatted;
    try {
        const formatter = new Intl.NumberFormat(locale === "ar" ? "ar" : "en", {
            style: "currency",
            currency: currency,
            currencyDisplay: "symbol",
            minimumFractionDigits: 2,
            maximumFractionDigits: digits
        });
        const symbol = marketGoldCurrencySymbol(locale, currency);
        formatted = formatter.formatToParts(numericValue).map(function (part) {
            return part.type === "currency" ? symbol : part.value;
        }).join("");
    } catch {
        formatted = new Intl.NumberFormat(locale === "ar" ? "ar" : "en", {
            minimumFractionDigits: 2,
            maximumFractionDigits: digits
        }).format(numericValue);
    }
    return formatted + " (" + currency + ")";
}

function marketGoldCurrencySymbol(locale, currency) {
    const knownSymbols = {
        JOD: "JD",
        SAR: "ر.س",
        AED: "د.إ",
        EGP: "E£",
        KWD: "د.ك",
        QAR: "ر.ق",
        BHD: "د.ب",
        OMR: "ر.ع."
    };
    if (knownSymbols[currency]) {
        return knownSymbols[currency];
    }
    try {
        return new Intl.NumberFormat(locale === "ar" ? "ar" : "en", {
            style: "currency",
            currency: currency,
            currencyDisplay: "symbol"
        }).formatToParts(0).find(function (part) {
            return part.type === "currency";
        })?.value || currency;
    } catch {
        return currency;
    }
}

function marketFormatGoldRate(value, locale, currency) {
    const numericValue = Number(value);
    if (!Number.isFinite(numericValue)) {
        return "—";
    }
    try {
        const formatter = new Intl.NumberFormat(locale === "ar" ? "ar" : "en", {
            style: "currency",
            currency: currency,
            currencyDisplay: "symbol",
            minimumFractionDigits: 2,
            maximumFractionDigits: 6
        });
        const formatted = formatter.formatToParts(numericValue).map(function (part) {
            return part.type === "currency" ? marketGoldCurrencySymbol(locale, currency) : part.value;
        }).join("");
        return formatted + " (" + currency + ")";
    } catch {
        return new Intl.NumberFormat(locale === "ar" ? "ar" : "en", {
            minimumFractionDigits: 2,
            maximumFractionDigits: 6
        }).format(numericValue) + " (" + currency + ")";
    }
}

function initializeGoldCurrency() {
    const selector = document.querySelector("[data-gold-currency]");
    if (!selector) {
        return null;
    }

    const payload = document.getElementById("goldCurrencyRates");
    const status = document.querySelector("[data-gold-currency-status]");
    const locale = document.documentElement.lang === "ar" ? "ar" : "en";
    const preferenceKey = "goldDisplayCurrency";
    let rates = {};
    try {
        rates = JSON.parse(payload ? payload.textContent : "{}");
    } catch {
        rates = {};
    }
    if (!rates || typeof rates !== "object" || Array.isArray(rates)) {
        rates = {};
    }

    const usdBaseRate = Number(rates.USD);
    Array.from(selector.options).forEach(function (option) {
        const rate = Number(rates[option.value]);
        if (!Number.isFinite(usdBaseRate) || usdBaseRate <= 0
            || !Number.isFinite(rate) || rate <= 0) {
            option.remove();
        }
    });
    const supported = new Set(Array.from(selector.options, function (option) {
        return option.value;
    }));
    let displayNames = null;
    try {
        displayNames = new Intl.DisplayNames([locale], { type: "currency" });
    } catch {
        displayNames = null;
    }
    Array.from(selector.options).forEach(function (option) {
        const code = option.value;
        let name = option.dataset.currencyName || code;
        if (displayNames) {
            try {
                name = displayNames.of(code) || name;
            } catch {
                name = option.dataset.currencyName || code;
            }
        }
        const symbol = marketGoldCurrencySymbol(locale, code);
        option.textContent = code + " — " + name + " (" + symbol + ")";
    });

    let storageAvailable = true;
    let savedCurrency = null;
    try {
        savedCurrency = localStorage.getItem(preferenceKey);
    } catch {
        storageAvailable = false;
        if (status) {
            status.textContent = selector.dataset.storageUnavailableMessage;
            status.hidden = false;
        }
    }
    if (savedCurrency && supported.has(savedCurrency)) {
        selector.value = savedCurrency;
    } else if (savedCurrency && status) {
        status.textContent = selector.dataset.unsupportedMessage;
        status.hidden = false;
    }

    if (supported.size === 0 || !selector.value) {
        selector.disabled = true;
        if (status && !status.textContent) {
            status.textContent = selector.dataset.ratesUnavailableMessage;
            status.hidden = false;
        }
    }
    let lastValidCurrency = selector.value;

    function currentCurrency() {
        return selector.value;
    }

    function convert(value, sourceCurrency, targetCurrency) {
        const amount = Number(value);
        const sourceRate = Number(rates[sourceCurrency]);
        const targetRate = Number(rates[targetCurrency]);
        if (!Number.isFinite(amount) || !Number.isFinite(sourceRate) || sourceRate <= 0
            || !Number.isFinite(targetRate) || targetRate <= 0) {
            return null;
        }
        return amount * targetRate / sourceRate;
    }

    function updateDisplay() {
        const currency = currentCurrency();
        if (!currency || !supported.has(currency)) {
            return;
        }
        document.querySelectorAll("[data-gold-price]").forEach(function (price) {
            const value = convert(price.dataset.sourceValue, price.dataset.sourceCurrency, currency);
            price.textContent = value === null
                ? price.dataset.unavailableLabel
                : marketFormatGoldPrice(value, locale, currency);
        });
        document.querySelectorAll("[data-gold-currency-code]").forEach(function (label) {
            label.textContent = currency;
        });
        const rateOutput = document.querySelector("[data-gold-usd-rate]");
        const usdBaseRate = convert(1, "USD", currency);
        if (rateOutput && usdBaseRate !== null) {
            rateOutput.textContent = marketFormatGoldRate(usdBaseRate, locale, currency);
        }
    }

    selector.addEventListener("change", function () {
        if (!supported.has(selector.value) || convert(1, "USD", selector.value) === null) {
            selector.value = lastValidCurrency;
            if (status) {
                status.textContent = selector.dataset.unsupportedMessage;
                status.hidden = false;
            }
            return;
        }
        lastValidCurrency = selector.value;
        if (storageAvailable) {
            try {
                localStorage.setItem(preferenceKey, selector.value);
            } catch {
                storageAvailable = false;
            }
        }
        if (status) {
            status.textContent = storageAvailable ? "" : selector.dataset.storageUnavailableMessage;
            status.hidden = storageAvailable;
        }
        updateDisplay();
        document.dispatchEvent(new CustomEvent("gold-display-currency-change", {
            detail: { currency: selector.value }
        }));
    });
    updateDisplay();

    return {
        currentCurrency: currentCurrency,
        convert: convert
    };
}

function marketFormatDate(timestamp, locale, includeTime) {
    const options = includeTime
        ? { dateStyle: "medium", timeStyle: "short" }
        : { dateStyle: "medium" };
    return new Intl.DateTimeFormat(locale === "ar" ? "ar" : "en", options)
        .format(new Date(timestamp));
}

function marketFormatTemplate(template, values) {
    return Object.entries(values).reduce(function (text, entry) {
        return text.replaceAll("{" + entry[0] + "}", String(entry[1]));
    }, template);
}

function marketCreateSvgElement(name, attributes, text) {
    const element = document.createElementNS("http://www.w3.org/2000/svg", name);
    Object.entries(attributes || {}).forEach(function (entry) {
        element.setAttribute(entry[0], String(entry[1]));
    });
    if (text !== undefined) {
        element.textContent = text;
    }
    return element;
}

function initializeCryptoMarket() {
    const payload = document.getElementById("cryptoMarketData");
    const table = document.getElementById("cryptoMarketTable");
    if (!payload || !table) {
        return;
    }

    let coins;
    try {
        coins = JSON.parse(payload.textContent);
    } catch {
        return;
    }
    if (!Array.isArray(coins)) {
        return;
    }

    const locale = document.documentElement.lang === "ar" ? "ar" : "en";
    const pageSize = 20;
    const search = document.getElementById("cryptoSearch");
    const sort = document.getElementById("cryptoSort");
    const summary = document.getElementById("cryptoResultsSummary");
    const pageStatus = document.getElementById("cryptoPageStatus");
    const previous = document.getElementById("cryptoPrevious");
    const next = document.getElementById("cryptoNext");
    const empty = document.getElementById("cryptoSearchEmpty");
    const body = table.querySelector("tbody");
    let currentPage = 1;

    function render() {
        const query = search.value.trim().toLocaleLowerCase(locale);
        const filtered = coins.filter(function (coin) {
            return coin.name.toLocaleLowerCase(locale).includes(query)
                || coin.symbol.toLocaleLowerCase(locale).includes(query);
        });
        const sorted = filtered.slice();
        const sortMode = sort.value;
        if (sortMode !== "market-cap") {
            sorted.sort(function (left, right) {
                if (sortMode.startsWith("price")) {
                    return sortMode === "price-asc"
                        ? left.price - right.price
                        : right.price - left.price;
                }
                if (left.change_24h === null) {
                    return right.change_24h === null ? 0 : 1;
                }
                if (right.change_24h === null) {
                    return -1;
                }
                return sortMode === "change-asc"
                    ? left.change_24h - right.change_24h
                    : right.change_24h - left.change_24h;
            });
        }

        const pageCount = Math.max(1, Math.ceil(sorted.length / pageSize));
        currentPage = Math.min(currentPage, pageCount);
        const startIndex = (currentPage - 1) * pageSize;
        const pageCoins = sorted.slice(startIndex, startIndex + pageSize);
        body.replaceChildren();

        pageCoins.forEach(function (coin) {
            const row = document.createElement("tr");
            [coin.name, coin.symbol].forEach(function (value) {
                const cell = document.createElement("td");
                cell.textContent = value;
                row.appendChild(cell);
            });
            const priceCell = document.createElement("td");
            priceCell.textContent = marketFormatUsd(coin.price, locale);
            row.appendChild(priceCell);

            const changeCell = document.createElement("td");
            if (coin.change_24h === null) {
                changeCell.textContent = empty.dataset.unavailableLabel;
            } else {
                changeCell.textContent = new Intl.NumberFormat(locale, {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                }).format(coin.change_24h) + "%";
                changeCell.className = coin.change_24h >= 0 ? "positive-change" : "negative-change";
            }
            row.appendChild(changeCell);
            body.appendChild(row);
        });

        table.hidden = sorted.length === 0;
        empty.hidden = sorted.length !== 0;
        summary.textContent = marketFormatTemplate(summary.dataset.showingFormat, {
            start: sorted.length === 0 ? 0 : startIndex + 1,
            end: Math.min(startIndex + pageSize, sorted.length),
            count: sorted.length
        });
        pageStatus.textContent = marketFormatTemplate(summary.dataset.pageFormat, {
            page: currentPage,
            pages: pageCount
        });
        previous.disabled = currentPage <= 1;
        next.disabled = currentPage >= pageCount;
    }

    search.addEventListener("input", function () {
        currentPage = 1;
        render();
    });
    sort.addEventListener("change", function () {
        currentPage = 1;
        render();
    });
    previous.addEventListener("click", function () {
        currentPage = Math.max(1, currentPage - 1);
        render();
    });
    next.addEventListener("click", function () {
        currentPage += 1;
        render();
    });
    empty.dataset.unavailableLabel = document.getElementById("cryptoMarketControls").dataset.unavailableLabel;
    render();
}

function initializeMarketCalculators(goldCurrency) {
    const goldCalculator = document.getElementById("goldCalculator");
    if (goldCalculator) {
        const weight = goldCalculator.querySelector("[data-gold-weight]");
        const karat = goldCalculator.querySelector("[data-gold-karat]");
        const output = goldCalculator.querySelector("[data-gold-value]");
        const perGramUsd24 = Number(goldCalculator.dataset.pricePerGramUsd);
        const locale = goldCalculator.dataset.locale;
        const updateGoldValue = function () {
            const grams = Number(weight.value);
            const purity = Number(karat.value) / 24;
            const displayCurrency = goldCurrency ? goldCurrency.currentCurrency() : null;
            const amountUsd = grams * perGramUsd24 * purity;
            const amount = displayCurrency ? goldCurrency.convert(amountUsd, "USD", displayCurrency) : null;
            output.textContent = Number.isFinite(grams) && grams >= 0
                && Number.isFinite(perGramUsd24) && perGramUsd24 > 0
                && amount !== null
                ? marketFormatGoldPrice(amount, locale, displayCurrency)
                : goldCalculator.dataset.unavailableLabel;
        };
        weight.addEventListener("input", updateGoldValue);
        karat.addEventListener("change", updateGoldValue);
        document.addEventListener("gold-display-currency-change", updateGoldValue);
        updateGoldValue();
    }

    const cryptoCalculator = document.getElementById("cryptoCalculator");
    if (cryptoCalculator) {
        const symbol = cryptoCalculator.querySelector("[data-crypto-symbol]");
        const quantity = cryptoCalculator.querySelector("[data-crypto-quantity]");
        const output = cryptoCalculator.querySelector("[data-crypto-value]");
        const locale = cryptoCalculator.dataset.locale;
        const updateCryptoValue = function () {
            const amount = Number(quantity.value);
            const price = Number(symbol.selectedOptions[0]?.dataset.price);
            output.textContent = Number.isFinite(amount) && amount >= 0 && Number.isFinite(price) && price > 0
                ? marketFormatUsd(amount * price, locale)
                : "—";
        };
        symbol.addEventListener("change", updateCryptoValue);
        quantity.addEventListener("input", updateCryptoValue);
        updateCryptoValue();
    }
}

function initializeMarketChart(chart, goldCurrency) {
    const svg = chart.querySelector("[data-chart-svg]");
    const tooltip = chart.querySelector("[data-chart-tooltip]");
    const slider = chart.querySelector("[data-chart-point-slider]");
    const summary = chart.querySelector("[data-chart-summary]");
    const selected = chart.querySelector("[data-chart-selected]");
    const status = chart.querySelector("[data-chart-status]");
    const staleNotice = chart.querySelector("[data-chart-stale]");
    const frame = chart.querySelector("[data-chart-frame]");
    const period = chart.querySelector("[data-chart-period]");
    const kind = chart.dataset.chartKind;
    const locale = chart.dataset.locale;
    let currency = chart.dataset.currency;
    const padding = { left: 100, right: 28, top: 24, bottom: 56 };
    const width = 1000;
    const height = 360;
    let points = [];
    let marker = null;
    let lastLoadedCoin = null;
    let lastLoadedDays = null;
    let inFlightHistoryKey = null;
    let abortController = null;
    let goldPoints = [];

    function showStatus(message) {
        status.textContent = message;
        status.hidden = !message;
        summary.textContent = message;
        frame.hidden = Boolean(message);
        staleNotice.hidden = true;
        slider.disabled = true;
        tooltip.hidden = true;
        selected.textContent = "";
    }

    function showPoint(index, positionTooltip) {
        if (!points[index]) {
            return;
        }
        const point = points[index];
        const x = point.x;
        const y = point.y;
        marker.setAttribute("cx", String(x));
        marker.setAttribute("cy", String(y));
        const date = marketFormatDate(point.t, locale, kind === "crypto");
        const price = kind === "gold"
            ? marketFormatGoldPrice(point.price, locale, currency)
            : marketFormatPrice(point.price, locale, currency);
        const text = marketFormatTemplate(chart.dataset.chartTooltipFormat, { date: date, price: price });
        tooltip.textContent = text;
        tooltip.hidden = false;
        selected.textContent = text;
        slider.value = String(index);

        if (positionTooltip) {
            const leftPercent = Math.min(86, Math.max(14, (x / width) * 100));
            const topPercent = Math.min(76, Math.max(16, (y / height) * 100));
            tooltip.style.left = leftPercent + "%";
            tooltip.style.top = topPercent + "%";
        }
    }

    function draw(pointsToDraw, assetLabel, periodLabel, stale) {
        points = pointsToDraw;
        if (points.length < 2) {
            showStatus(chart.dataset.noDataMessage);
            return;
        }
        status.hidden = true;
        frame.hidden = false;
        staleNotice.hidden = !stale;
        summary.textContent = marketFormatTemplate(chart.dataset.chartSummaryFormat, {
            asset: assetLabel,
            period: periodLabel,
            currency: currency
        });
        svg.replaceChildren();
        const minTime = points[0].t;
        const maxTime = points[points.length - 1].t;
        const rawMin = Math.min.apply(null, points.map(function (point) { return point.price; }));
        const rawMax = Math.max.apply(null, points.map(function (point) { return point.price; }));
        const rawRange = rawMax - rawMin;
        const paddingValue = rawRange === 0 ? Math.max(Math.abs(rawMax) * 0.05, 0.00000001) : rawRange * 0.05;
        const minPrice = Math.max(0, rawMin - paddingValue);
        const maxPrice = rawMax + paddingValue;
        const plotWidth = width - padding.left - padding.right;
        const plotHeight = height - padding.top - padding.bottom;
        const timeRange = Math.max(maxTime - minTime, 1);
        const priceRange = Math.max(maxPrice - minPrice, Number.EPSILON);

        const title = marketCreateSvgElement("title", {}, summary.textContent);
        svg.appendChild(title);
        for (let tick = 0; tick <= 4; tick += 1) {
            const ratio = tick / 4;
            const y = padding.top + plotHeight * ratio;
            const value = maxPrice - priceRange * ratio;
            svg.appendChild(marketCreateSvgElement("line", {
                x1: padding.left,
                y1: y,
                x2: width - padding.right,
                y2: y,
                class: "market-chart-gridline"
            }));
            svg.appendChild(marketCreateSvgElement("text", {
                x: padding.left - 10,
                y: y + 4,
                "text-anchor": "end",
                class: "market-chart-axis-label"
            }, kind === "gold"
                ? marketFormatGoldPrice(value, locale, currency)
                : marketFormatPrice(value, locale, currency)));
        }

        points = points.map(function (point) {
            point.x = padding.left + ((point.t - minTime) / timeRange) * plotWidth;
            point.y = padding.top + ((maxPrice - point.price) / priceRange) * plotHeight;
            return point;
        });

        const path = points.map(function (point, index) {
            return (index === 0 ? "M " : "L ") + point.x.toFixed(2) + " " + point.y.toFixed(2);
        }).join(" ");
        svg.appendChild(marketCreateSvgElement("path", { d: path, class: "market-chart-line" }));

        [0, Math.floor((points.length - 1) / 2), points.length - 1].forEach(function (index) {
            const point = points[index];
            svg.appendChild(marketCreateSvgElement("text", {
                x: point.x,
                y: height - 19,
                "text-anchor": index === 0 ? "start" : (index === points.length - 1 ? "end" : "middle"),
                class: "market-chart-axis-label"
            },             marketFormatDate(point.t, locale, kind === "crypto" && Number(period.value) === 1)));
        });

        marker = marketCreateSvgElement("circle", {
            cx: points[points.length - 1].x,
            cy: points[points.length - 1].y,
            r: 6,
            class: "market-chart-marker"
        });
        svg.appendChild(marker);
        svg.setAttribute("aria-label", summary.textContent);
        slider.max = String(points.length - 1);
        slider.disabled = false;
        showPoint(points.length - 1, true);
    }

    function renderGoldRange() {
        const days = Number(period.value);
        const cutoff = Date.now() - days * 24 * 60 * 60 * 1000;
        const goldKarat = chart.querySelector("[data-chart-karat]");
        const karat = goldKarat ? Number(goldKarat.value) : 24;
        currency = goldCurrency ? goldCurrency.currentCurrency() : "";
        const currencyRate = goldCurrency ? goldCurrency.convert(1, "USD", currency) : null;
        if (currencyRate === null) {
            showStatus(chart.dataset.rateUnavailableMessage);
            return;
        }
        const selectedPoints = goldPoints.filter(function (point) {
            return point.t >= cutoff;
        }).map(function (point) {
            return {
                t: point.t,
                price: point.price / 31.1034768 * (karat / 24) * currencyRate
            };
        });
        const label = period.selectedOptions[0].dataset.rangeLabel;
        draw(
            selectedPoints,
            chart.dataset.goldAssetLabel + " " + karat + "K",
            label,
            chart.dataset.chartStale === "true"
        );
    }

    async function loadCryptoHistory() {
        const coin = chart.querySelector("[data-chart-coin]");
        const button = chart.querySelector("[data-chart-load]");
        if (!coin || !coin.value) {
            showStatus(chart.dataset.noDataMessage);
            return;
        }
        const requestedCoin = coin.value;
        const requestedDays = period.value;
        const requestKey = requestedCoin + ":" + requestedDays;
        if (inFlightHistoryKey === requestKey) {
            return;
        }
        if (lastLoadedCoin === requestedCoin && lastLoadedDays === requestedDays && points.length > 1) {
            return;
        }
        if (abortController) {
            abortController.abort();
        }
        abortController = new AbortController();
        const requestController = abortController;
        inFlightHistoryKey = requestKey;
        button.disabled = true;
        status.textContent = chart.dataset.loadingMessage;
        status.hidden = false;
        summary.textContent = chart.dataset.loadingMessage;
        frame.hidden = true;
        slider.disabled = true;
        staleNotice.hidden = true;

        const url = new URL(chart.dataset.historyUrl, window.location.href);
        url.searchParams.set("type", "crypto");
        url.searchParams.set("id", requestedCoin);
        url.searchParams.set("days", requestedDays);
        try {
            const response = await fetch(url, {
                headers: { "Accept": "application/json" },
                cache: "no-store",
                credentials: "same-origin",
                signal: requestController.signal
            });
            let result;
            try {
                result = await response.json();
            } catch {
                throw new Error(chart.dataset.requestError);
            }
            if (!response.ok || !result.ok || !Array.isArray(result.points)) {
                throw new Error(result.message || chart.dataset.requestError);
            }
            if (requestController.signal.aborted || coin.value !== requestedCoin || period.value !== requestedDays) {
                return;
            }
            const historyPoints = result.points.map(function (point) {
                return { t: Number(point.t), price: Number(point.price) };
            }).filter(function (point) {
                return Number.isFinite(point.t) && Number.isFinite(point.price) && point.price > 0;
            });
            if (historyPoints.length < 2) {
                throw new Error(chart.dataset.noDataMessage);
            }
            lastLoadedCoin = requestedCoin;
            lastLoadedDays = requestedDays;
            chart.dataset.chartStale = result.stale ? "true" : "false";
            draw(
                historyPoints,
                result.coin.name + " (" + result.coin.symbol + ")",
                period.selectedOptions[0].dataset.rangeLabel,
                result.stale
            );
        } catch (error) {
            if (error.name !== "AbortError") {
                showStatus(error.message || chart.dataset.requestError);
            }
        } finally {
            if (abortController === requestController) {
                abortController = null;
                inFlightHistoryKey = null;
                button.disabled = false;
            }
        }
    }

    slider.addEventListener("input", function () {
        showPoint(Number(slider.value), true);
    });
    svg.addEventListener("pointermove", function (event) {
        if (points.length < 2) {
            return;
        }
        const rect = svg.getBoundingClientRect();
        const chartX = (event.clientX - rect.left) * (width / rect.width);
        const ratio = Math.min(1, Math.max(0, (chartX - padding.left) / (width - padding.left - padding.right)));
        const targetTime = points[0].t + ratio * (points[points.length - 1].t - points[0].t);
        let nearestIndex = 0;
        let nearestDistance = Infinity;
        points.forEach(function (point, index) {
            const distance = Math.abs(point.t - targetTime);
            if (distance < nearestDistance) {
                nearestDistance = distance;
                nearestIndex = index;
            }
        });
        showPoint(nearestIndex, true);
    });

    if (kind === "gold") {
        try {
            const rows = JSON.parse(document.getElementById("goldHistoryData").textContent);
            goldPoints = rows.map(function (point) {
                return { t: Date.parse(point.d + "T00:00:00Z"), price: Number(point.c) };
            }).filter(function (point) {
                return Number.isFinite(point.t) && Number.isFinite(point.price) && point.price > 0;
            }).sort(function (left, right) {
                return left.t - right.t;
            });
            period.addEventListener("change", renderGoldRange);
            const goldKarat = chart.querySelector("[data-chart-karat]");
            if (goldKarat) {
                goldKarat.addEventListener("change", renderGoldRange);
            }
            document.addEventListener("gold-display-currency-change", renderGoldRange);
            renderGoldRange();
        } catch {
            showStatus(chart.dataset.noDataMessage);
        }
        return;
    }

    const coin = chart.querySelector("[data-chart-coin]");
    const loadButton = chart.querySelector("[data-chart-load]");
    loadButton.addEventListener("click", loadCryptoHistory);
    coin.addEventListener("change", function () {
        if (abortController) {
            abortController.abort();
            abortController = null;
            inFlightHistoryKey = null;
            loadButton.disabled = false;
        }
        lastLoadedCoin = null;
        lastLoadedDays = null;
        points = [];
        svg.replaceChildren();
        tooltip.hidden = true;
        selected.textContent = "";
        frame.hidden = true;
        status.textContent = chart.dataset.selectCoinMessage;
        status.hidden = false;
        summary.textContent = chart.dataset.selectCoinMessage;
        staleNotice.hidden = true;
    });
    period.addEventListener("change", function () {
        const shouldReload = abortController !== null || lastLoadedCoin === coin.value;
        if (abortController) {
            abortController.abort();
            abortController = null;
            inFlightHistoryKey = null;
            loadButton.disabled = false;
        }
        lastLoadedDays = null;
        if (shouldReload) {
            loadCryptoHistory();
        }
    });
}

initializeCryptoMarket();
const goldCurrency = initializeGoldCurrency();
initializeMarketCalculators(goldCurrency);
document.querySelectorAll("[data-market-chart]").forEach(function (chart) {
    initializeMarketChart(chart, goldCurrency);
});
