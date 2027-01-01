(function () {
    const databaseName = "smartCurrencyLocalHistory";
    const databaseVersion = 2;

    function openDatabase() {
        return new Promise(function (resolve, reject) {
            const request = window.indexedDB.open(databaseName, databaseVersion);
            request.onupgradeneeded = function (event) {
                const database = request.result;
                const transaction = request.transaction;
                const store = event.oldVersion === 0
                    ? database.createObjectStore("records", { keyPath: "id" })
                    : transaction.objectStore("records");
                if (!store.indexNames.contains("byOwnerKey")) {
                    store.createIndex("byOwnerKey", "ownerKey", { unique: false });
                }
                if (event.oldVersion < 2) {
                    const cursorRequest = store.openCursor();
                    cursorRequest.onsuccess = function () {
                        const cursor = cursorRequest.result;
                        if (!cursor) {
                            return;
                        }
                        const record = cursor.value;
                        if (typeof record.ownerKey !== "string" && record.userId !== undefined) {
                            record.ownerKey = "account:" + String(record.userId);
                            cursor.update(record);
                        }
                        cursor.continue();
                    };
                }
            };
            request.onsuccess = function () {
                resolve(request.result);
            };
            request.onerror = function () {
                reject(request.error || new Error("IndexedDB open failed."));
            };
        });
    }

    function saveRecord(ownerKey, result, note) {
        return openDatabase().then(function (database) {
            return new Promise(function (resolve, reject) {
                const transaction = database.transaction("records", "readwrite");
                transaction.objectStore("records").add({
                    id: crypto.randomUUID(),
                    ownerKey: ownerKey,
                    userId: ownerKey.startsWith("account:") ? ownerKey.slice("account:".length) : null,
                    fromCurrency: result.from,
                    toCurrency: result.to,
                    amount: result.amount,
                    exchangeRate: result.rate,
                    convertedAmount: result.converted,
                    createdAt: new Date().toISOString(),
                    note: note || ""
                });
                transaction.oncomplete = function () {
                    database.close();
                    resolve();
                };
                transaction.onerror = transaction.onabort = function () {
                    database.close();
                    reject(transaction.error || new Error("IndexedDB write failed."));
                };
            });
        });
    }

    function readRecords(ownerKey) {
        return openDatabase().then(function (database) {
            return new Promise(function (resolve, reject) {
                const transaction = database.transaction("records", "readonly");
                const request = transaction.objectStore("records")
                    .index("byOwnerKey")
                    .openCursor(IDBKeyRange.only(ownerKey));
                const records = [];
                request.onsuccess = function () {
                    const cursor = request.result;
                    if (cursor) {
                        const record = cursor.value;
                        if (isValidRecord(record, ownerKey)) {
                            records.push(record);
                        }
                        cursor.continue();
                    }
                };
                transaction.oncomplete = function () {
                    database.close();
                    records.sort(function (left, right) {
                        return right.createdAt.localeCompare(left.createdAt);
                    });
                    resolve(records);
                };
                transaction.onerror = transaction.onabort = function () {
                    database.close();
                    reject(transaction.error || new Error("IndexedDB read failed."));
                };
            });
        });
    }

    function deleteRecord(ownerKey, recordId) {
        return openDatabase().then(function (database) {
            return new Promise(function (resolve, reject) {
                const transaction = database.transaction("records", "readwrite");
                const store = transaction.objectStore("records");
                const request = store.get(recordId);
                request.onsuccess = function () {
                    if (request.result && request.result.ownerKey === ownerKey) {
                        store.delete(recordId);
                    }
                };
                transaction.oncomplete = function () {
                    database.close();
                    resolve();
                };
                transaction.onerror = transaction.onabort = function () {
                    database.close();
                    reject(transaction.error || new Error("IndexedDB delete failed."));
                };
            });
        });
    }

    function clearRecords(ownerKey) {
        return openDatabase().then(function (database) {
            return new Promise(function (resolve, reject) {
                const transaction = database.transaction("records", "readwrite");
                const request = transaction.objectStore("records")
                    .index("byOwnerKey")
                    .openCursor(IDBKeyRange.only(ownerKey));
                request.onsuccess = function () {
                    const cursor = request.result;
                    if (cursor) {
                        cursor.delete();
                        cursor.continue();
                    }
                };
                transaction.oncomplete = function () {
                    database.close();
                    resolve();
                };
                transaction.onerror = transaction.onabort = function () {
                    database.close();
                    reject(transaction.error || new Error("IndexedDB clear failed."));
                };
            });
        });
    }

    function isValidRecord(record, ownerKey) {
        const expectedUserId = ownerKey.startsWith("account:") ? ownerKey.slice("account:".length) : null;
        return record && record.ownerKey === ownerKey
            && record.userId === expectedUserId
            && typeof record.id === "string"
            && /^[A-Z]{3}$/.test(record.fromCurrency)
            && /^[A-Z]{3}$/.test(record.toCurrency)
            && typeof record.amount === "number" && Number.isFinite(record.amount) && record.amount > 0
            && typeof record.exchangeRate === "number" && Number.isFinite(record.exchangeRate) && record.exchangeRate > 0
            && typeof record.convertedAmount === "number" && Number.isFinite(record.convertedAmount) && record.convertedAmount >= 0
            && typeof record.createdAt === "string"
            && Number.isFinite(Date.parse(record.createdAt))
            && typeof record.note === "string";
    }

    function textCell(row, value, className) {
        const cell = document.createElement("td");
        cell.textContent = value;
        if (className) {
            cell.className = className;
        }
        row.appendChild(cell);
    }

    function renderHistory(container, records) {
        const body = container.querySelector("[data-history-body]");
        const empty = container.querySelector("[data-history-empty]");
        const table = container.querySelector("[data-history-table]");
        const limit = Number(container.dataset.limit || 0);
        const currencyMinorUnits = JSON.parse(container.dataset.currencyMinorUnits || "{}");
        const visibleRecords = limit > 0 ? records.slice(0, limit) : records;
        body.replaceChildren();

        visibleRecords.forEach(function (record) {
            const row = document.createElement("tr");
            textCell(row, record.fromCurrency);
            textCell(row, record.toCurrency);
            textCell(row, formatAmount(record.amount, record.fromCurrency, container.dataset.locale, currencyMinorUnits));
            textCell(row, formatAmount(record.convertedAmount, record.toCurrency, container.dataset.locale, currencyMinorUnits), "success-text");
            textCell(row, "1 " + record.fromCurrency + " = "
                + formatNumber(record.exchangeRate, container.dataset.locale)
                + " " + record.toCurrency);
            textCell(row, formatDate(record.createdAt, container.dataset.locale));
            if (container.dataset.allowDelete === "true") {
                const actions = document.createElement("td");
                const button = document.createElement("button");
                button.type = "button";
                button.className = "delete-button";
                button.dataset.deleteRecord = record.id;
                button.textContent = container.dataset.deleteLabel;
                actions.appendChild(button);
                row.appendChild(actions);
            }
            body.appendChild(row);
        });

        table.hidden = visibleRecords.length === 0;
        empty.hidden = visibleRecords.length !== 0;
        const moreLink = container.querySelector("[data-history-more]");
        if (moreLink) {
            moreLink.hidden = limit <= 0 || records.length <= limit;
        }
        updateDashboardStats(records);
        const clearButton = container.querySelector("[data-history-clear]");
        if (clearButton) {
            clearButton.disabled = records.length === 0;
        }
    }

    function updateDashboardStats(records) {
        const stats = document.querySelector("[data-local-history-stats]");
        if (!stats) {
            return;
        }
        stats.querySelector('[data-stat="count"]').textContent = String(records.length);
        const latest = records[0];
        stats.querySelector('[data-stat="latest"]').textContent = latest
            ? formatDate(latest.createdAt, stats.dataset.locale)
            : "—";

        const sourceCounts = new Map();
        records.forEach(function (record) {
            sourceCounts.set(record.fromCurrency, (sourceCounts.get(record.fromCurrency) || 0) + 1);
        });
        const mostUsed = Array.from(sourceCounts.entries())
            .sort(function (left, right) {
                return right[1] - left[1] || left[0].localeCompare(right[0]);
            })[0];
        stats.querySelector('[data-stat="source"]').textContent = mostUsed ? mostUsed[0] : "—";
    }

    function formatNumber(value, locale) {
        return new Intl.NumberFormat(locale === "ar" ? "ar" : "en", {
            maximumFractionDigits: 6
        }).format(Number(value));
    }

    function formatAmount(value, currency, locale, currencyMinorUnits) {
        const digits = Number.isInteger(currencyMinorUnits[currency]) ? currencyMinorUnits[currency] : 2;
        return new Intl.NumberFormat(locale === "ar" ? "ar" : "en", {
            style: "currency",
            currency: currency,
            minimumFractionDigits: digits,
            maximumFractionDigits: digits
        }).format(Number(value));
    }

    function formatDate(value, locale) {
        return new Intl.DateTimeFormat(locale === "ar" ? "ar" : "en", {
            dateStyle: "medium",
            timeStyle: "short"
        }).format(new Date(value));
    }

    function showOperationError(container) {
        const message = container.querySelector("[data-history-error]");
        if (message) {
            message.hidden = false;
        }
    }

    async function handleConversionCompleted(event) {
        const ownerKey = event.detail?.ownerKey;
        if (!ownerKey) {
            return;
        }

        const warning = document.querySelector("[data-history-save-warning]");
        if (!window.indexedDB || !window.crypto || !window.crypto.randomUUID) {
            if (warning) {
                warning.hidden = false;
            }
            return;
        }

        try {
            await saveRecord(ownerKey, event.detail.result, "");
            const containers = Array.from(document.querySelectorAll("[data-local-history]"))
                .filter(function (container) { return container.dataset.historyOwnerKey === ownerKey; });
            for (const container of containers) {
                renderHistory(container, await readRecords(ownerKey));
            }
        } catch {
            if (warning) {
                warning.hidden = false;
            }
            document.querySelectorAll("[data-local-history]").forEach(showOperationError);
        }
    }

    async function initializeHistory(container) {
        const ownerKey = container.dataset.historyOwnerKey;
        if (!ownerKey || !window.indexedDB) {
            const empty = container.querySelector("[data-history-empty]");
            empty.textContent = container.dataset.unsupportedMessage;
            empty.hidden = false;
            const clearButton = container.querySelector("[data-history-clear]");
            if (clearButton) {
                clearButton.disabled = true;
            }
            return;
        }

        try {
            const records = await readRecords(ownerKey);
            renderHistory(container, records);
        } catch {
            showOperationError(container);
            const empty = container.querySelector("[data-history-empty]");
            empty.textContent = container.dataset.unsupportedMessage;
            empty.hidden = false;
            const clearButton = container.querySelector("[data-history-clear]");
            if (clearButton) {
                clearButton.disabled = true;
            }
            return;
        }

        container.addEventListener("click", async function (event) {
            const deleteButton = event.target.closest("[data-delete-record]");
            if (deleteButton) {
                if (!window.confirm(container.dataset.deleteConfirm)) {
                    return;
                }
                try {
                    await deleteRecord(ownerKey, deleteButton.dataset.deleteRecord);
                    renderHistory(container, await readRecords(ownerKey));
                } catch {
                    showOperationError(container);
                }
                return;
            }

            if (event.target.closest("[data-history-clear]")) {
                if (!window.confirm(container.dataset.clearConfirm)) {
                    return;
                }
                try {
                    await clearRecords(ownerKey);
                    renderHistory(container, []);
                } catch {
                    showOperationError(container);
                }
            }
        });
    }

    document.querySelectorAll("[data-local-history]").forEach(function (container) {
        initializeHistory(container);
    });
    document.addEventListener("currency-conversion-completed", function (event) {
        handleConversionCompleted(event);
    });

    const saveTarget = document.querySelector("[data-save-conversion]");
    if (saveTarget) {
        const ownerKey = saveTarget.dataset.historyOwnerKey;
        const result = {
            amount: Number(saveTarget.dataset.amount),
            from: saveTarget.dataset.from,
            to: saveTarget.dataset.to,
            rate: Number(saveTarget.dataset.rate),
            converted: Number(saveTarget.dataset.converted)
        };
        const warning = document.querySelector("[data-history-save-warning]");
        if (!window.indexedDB || !window.crypto || !window.crypto.randomUUID) {
            warning.hidden = false;
        } else {
            saveRecord(ownerKey, result, "").catch(function () {
                warning.hidden = false;
            });
        }
    }
})();
