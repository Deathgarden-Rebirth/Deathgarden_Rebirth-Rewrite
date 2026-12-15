// Pak manager upload form: sends each file in chunks with a progress bar, retries chunks that fail,
// and resumes an interrupted upload when the same file is submitted again.

const form = document.getElementById('fileUploadForm');
const container = document.getElementById('fileInputsContainer');
const progressList = document.getElementById('uploadProgress');
const submitButton = document.getElementById('uploadSubmit');
const csrfToken = document.querySelector('meta[name="csrf-token"]').content;

// Seconds to wait before each retry of a failed request, about four minutes in total
const RETRY_DELAYS = [1, 2, 4, 8, 15, 30, 30, 30, 60, 60];
const REQUEST_TIMEOUT_MS = 120_000;

let uploading = false;

// ---- Form rows ----------------------------------------------------------------------------------

function guessGamePath(fileName) {
    switch (fileName) {
        case 'TheExit_BE.exe':
            return './TheExit/Binaries/Win64/' + fileName;
        case 'BEClient_x64.dll':
            return './TheExit/Binaries/Win64/BattlEye/' + fileName;
        case 'DeathgardenRP.ini':
        case 'steam_api64.dll':
        case 'steam_api64_o.dll':
            return './Engine/Binaries/ThirdParty/Steamworks/Steamv139/Win64/' + fileName;
        case 'menuarrow.cur':
            return './Engine/Content/Slate/Common/' + fileName;
    }

    switch (fileName.split('.').pop()) {
        case 'pak':
        case 'sig':
            return './TheExit/Content/Paks/' + fileName;
        default:
            return './' + fileName;
    }
}

const rowTemplate = document.getElementById('fileRowTemplate');

function addRow(after = null) {
    const row = rowTemplate.content.firstElementChild.cloneNode(true);
    container.insertBefore(row, after ? after.nextElementSibling : null);
    return row;
}

/** Shows the chosen file in its row and suggests where it goes in the game folder. */
function showFile(row, file, suggestPath = true) {
    if (suggestPath) {
        row.querySelector('input[name="game_path[]"]').value = file ? guessGamePath(file.name) : '';
    }

    const label = row.querySelector('[data-file-label]');
    label.dataset.empty ??= label.textContent;
    label.textContent = file ? `${file.name} (${formatBytes(file.size)})` : label.dataset.empty;
    label.classList.toggle('text-white', !!file);
}

const fileNotice = document.getElementById('fileNotice');

function showNotice(text) {
    fileNotice.textContent = text;
    fileNotice.classList.toggle('hidden', !text);
}

/**
 * Puts files into rows, starting with `row`, then into new rows below it, so each file
 * still gets its own path and install/remove choice. The server tells files apart by name only,
 * so a name that is already in another row (or twice in the selection) is skipped.
 *
 * @param {HTMLElement} row
 * @param {{file: File, path: string}[]} entries
 */
function placeFiles(row, entries) {
    const input = row.querySelector('input[name="files[]"]');
    const taken = new Set(
        Array.from(container.querySelectorAll('input[name="files[]"]'))
            .filter((other) => other !== input && other.files.length)
            .map((other) => other.files[0].name),
    );

    const skipped = [];
    const accepted = entries.filter(({ file }) => {
        if (taken.has(file.name)) {
            skipped.push(file.name);
            return false;
        }
        taken.add(file.name);
        return true;
    });

    let current = row;
    for (const [index, { file, path }] of accepted.entries()) {
        if (index > 0) {
            current = addRow(current);
        }
        current.querySelector('.row-progress')?.remove();
        current.querySelector('input[name="files[]"]').files = filesList([file]);
        showFile(current, file, false);
        current.querySelector('input[name="game_path[]"]').value = path;
    }

    if (!accepted.length) {
        input.files = filesList([]);
        showFile(row, null);
    }

    showNotice(
        skipped.length
            ? `Skipped ${[...new Set(skipped)].join(', ')}: a file with the same name is already in this upload, and files are told apart by name only.`
            : '',
    );
}

container.addEventListener('change', (event) => {
    const input = event.target;
    if (input.name !== 'files[]') {
        return;
    }

    placeFiles(
        input.closest('.file-row'),
        Array.from(input.files, (file) => ({ file, path: guessGamePath(file.name) })),
    );
});

// ---- Folders ------------------------------------------------------------------------------------

const GAME_FOLDERS = ['engine', 'theexit'];
const JUNK_FILES = ['thumbs.db', 'desktop.ini', '.ds_store'];
const FOLDER_CONFIRM_THRESHOLD = 50;

/**
 * Works out each file's place in the game folder from its path inside the chosen folder. That works when
 * the folder is laid out like the game folder: it is the game folder itself, it has Engine or TheExit
 * directly inside, or it is Engine or TheExit. Otherwise each file's path is guessed from its name.
 */
function folderEntries(files) {
    files = files.filter((file) => !JUNK_FILES.includes(file.name.toLowerCase()));
    const parts = files.map((file) => file.webkitRelativePath.split('/'));

    const isGameFolder = (name) => GAME_FOLDERS.includes(name?.toLowerCase());
    const chosenIsGameFolder = parts.some((path) => isGameFolder(path[0]));
    const containsGameFolders = parts.some((path) => path.length > 2 && isGameFolder(path[1]));

    return files.map((file, index) => {
        const path = parts[index];
        if (chosenIsGameFolder) {
            return { file, path: './' + path.join('/') };
        }
        if (containsGameFolders && isGameFolder(path[1])) {
            return { file, path: './' + path.slice(1).join('/') };
        }
        return { file, path: guessGamePath(file.name) };
    });
}

const folderInput = document.getElementById('folderInput');

document.getElementById('addFolderButton')?.addEventListener('click', () => folderInput.click());

folderInput?.addEventListener('change', () => {
    const entries = folderEntries(Array.from(folderInput.files));
    folderInput.value = '';

    if (!entries.length) {
        showNotice('That folder has no files to upload.');
        return;
    }

    if (
        entries.length > FOLDER_CONFIRM_THRESHOLD &&
        !confirm(`Add all ${entries.length} files from this folder?`)
    ) {
        return;
    }

    // Fill the last row if it is still empty, otherwise start below it
    const lastRow = container.lastElementChild;
    const lastIsEmpty = !lastRow.querySelector('input[name="files[]"]').files.length;
    const target = lastIsEmpty ? lastRow : addRow(lastRow);
    placeFiles(target, entries);

    // Every file was skipped: don't leave behind the empty row made for them
    if (!lastIsEmpty && !target.querySelector('input[name="files[]"]').files.length) {
        target.remove();
    }
});

// A browser restoring the form after a reload (Firefox does) fills in files without a change event
for (const input of container.querySelectorAll('input[name="files[]"]')) {
    if (input.files.length) {
        showFile(input.closest('.file-row'), input.files[0], false);
    }
}

function filesList(files) {
    const transfer = new DataTransfer();
    files.forEach((file) => transfer.items.add(file));
    return transfer.files;
}

container.addEventListener('click', (event) => {
    const removeButton = event.target.closest('[data-remove-row]');
    if (removeButton && !uploading) {
        removeButton.closest('.file-row').remove();
    }
});

document.getElementById('addFileInput')?.addEventListener('click', () => {
    addRow().querySelector('input[type="file"]').focus();
});

// ---- File list ----------------------------------------------------------------------------------

document.addEventListener('click', async (event) => {
    const historyToggle = event.target.closest('.history-toggle');
    if (historyToggle) {
        const expanded = historyToggle.getAttribute('aria-expanded') === 'true';
        historyToggle.setAttribute('aria-expanded', String(!expanded));
        historyToggle.querySelector('svg').classList.toggle('rotate-180', !expanded);
        document.getElementById(historyToggle.getAttribute('aria-controls')).classList.toggle('hidden', expanded);
        return;
    }

    const copyButton = event.target.closest('[data-copy-hash]');
    if (copyButton) {
        const hash = copyButton.dataset.copyHash;
        // The clipboard API only exists on HTTPS pages and localhost
        if (!navigator.clipboard) {
            window.prompt('Hash', hash);
            return;
        }

        await navigator.clipboard.writeText(hash);
        const label = copyButton.querySelector('[data-copy-label]');
        const original = label.textContent;
        label.textContent = 'Copied';
        setTimeout(() => (label.textContent = original), 1500);
    }
});

window.addEventListener('beforeunload', (event) => {
    if (uploading) {
        event.preventDefault();
    }
});

// ---- Progress display ---------------------------------------------------------------------------

function formatBytes(bytes) {
    if (bytes >= 1024 ** 3) return (bytes / 1024 ** 3).toFixed(2) + ' GB';
    if (bytes >= 1024 ** 2) return (bytes / 1024 ** 2).toFixed(1) + ' MB';
    if (bytes >= 1024) return (bytes / 1024).toFixed(1) + ' kB';
    return bytes + ' B';
}

function formatDuration(seconds) {
    if (!isFinite(seconds)) return '';
    seconds = Math.round(seconds);
    if (seconds >= 3600) return `${Math.floor(seconds / 3600)}h ${Math.floor((seconds % 3600) / 60)}m`;
    if (seconds >= 60) return `${Math.floor(seconds / 60)}m ${seconds % 60}s`;
    return `${seconds}s`;
}

function createElement(tag, className, text = '') {
    const element = document.createElement(tag);
    element.className = className;
    element.textContent = text;
    return element;
}

const overallStatus = createElement('div', 'text-sm font-medium text-white');

const ROW_STATE_CLASSES = ['border-slate-600', 'border-indigo-500', 'border-green-600', 'border-red-500'];

function setRowState(row, borderClass) {
    row.classList.remove(...ROW_STATE_CLASSES);
    row.classList.add(borderClass);
}

/** Adds a progress bar to the bottom of a file's row in the form. */
function createProgressItem(row, file) {
    row.querySelector('.row-progress')?.remove();

    const item = createElement('div', 'row-progress mt-3 border-t border-slate-700 pt-3');
    const header = createElement('div', 'flex flex-wrap justify-between gap-x-4 gap-y-1 text-xs');
    const status = createElement('span', 'min-w-0 text-slate-400', 'Waiting');
    const stats = createElement('span', 'shrink-0 text-slate-400 tabular-nums');
    header.append(status, stats);

    const track = createElement('div', 'mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-slate-700');
    const bar = createElement('div', 'h-full bg-indigo-500 transition-[width] duration-200');
    bar.style.width = '0%';
    track.append(bar);

    item.append(header, track);
    row.append(item);

    // Shown whenever no retry or resume message is
    let defaultStatus = 'Waiting';

    // Recent (time, bytes) samples, for a speed that follows the connection rather than the whole upload
    let samples = [];

    return {
        start() {
            setRowState(row, 'border-indigo-500');
            defaultStatus = 'Uploading';
            this.status('');
        },
        update(sent) {
            const now = performance.now();
            samples.push({ now, sent });
            samples = samples.filter((sample) => now - sample.now < 5000);

            const percent = file.size ? (sent / file.size) * 100 : 100;
            bar.style.width = percent.toFixed(1) + '%';

            const parts = [`${formatBytes(sent)} / ${formatBytes(file.size)}`, `${Math.floor(percent)}%`];
            const oldest = samples[0];
            const elapsed = (now - oldest.now) / 1000;
            if (elapsed > 0.5 && sent > oldest.sent) {
                const speed = (sent - oldest.sent) / elapsed;
                parts.push(`${formatBytes(speed)}/s`, `${formatDuration((file.size - sent) / speed)} left`);
            }
            stats.textContent = parts.join(' · ');
        },
        status(text, isError = false) {
            status.textContent = text || defaultStatus;
            status.classList.toggle('text-red-400', isError);
            status.classList.toggle('text-slate-400', !isError);
        },
        done() {
            samples = [];
            bar.style.width = '100%';
            bar.classList.replace('bg-indigo-500', 'bg-green-500');
            setRowState(row, 'border-green-600');
            defaultStatus = 'Uploaded';
            stats.textContent = formatBytes(file.size);
            this.status('');
        },
        failed() {
            bar.classList.replace('bg-indigo-500', 'bg-red-500');
            setRowState(row, 'border-red-500');
        },
    };
}

// ---- Requests -----------------------------------------------------------------------------------

class FatalUploadError extends Error {}

/**
 * Sends a request with XHR, the only browser API that reports upload progress.
 * Resolves with the status and parsed JSON body for every HTTP response; rejects only on network failures.
 */
function send(method, url, { body = null, headers = {}, onProgress = null } = {}) {
    return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open(method, url);
        xhr.timeout = REQUEST_TIMEOUT_MS;
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.setRequestHeader('X-CSRF-TOKEN', csrfToken);
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        for (const [name, value] of Object.entries(headers)) {
            xhr.setRequestHeader(name, value);
        }

        if (onProgress) {
            xhr.upload.addEventListener('progress', (event) => onProgress(event.loaded));
        }

        xhr.addEventListener('load', () => {
            let data = null;
            try {
                data = JSON.parse(xhr.responseText);
            } catch {
                // Not JSON, e.g. a proxy error page
            }
            resolve({ status: xhr.status, data });
        });
        xhr.addEventListener('error', () => reject(new Error('Connection lost.')));
        xhr.addEventListener('timeout', () => reject(new Error('The server stopped responding.')));

        xhr.send(body);
    });
}

function sendJson(method, url, payload) {
    return send(method, url, { body: JSON.stringify(payload), headers: { 'Content-Type': 'application/json' } });
}

function responseError(response) {
    switch (response.status) {
        case 401:
        case 419:
            return 'Your session expired. Reload the page and choose the same files again: the upload continues where it stopped.';
        case 403:
            return "You don't have permission to upload files.";
        case 413:
            return "The web server rejected a chunk as too large. Its upload limit needs to be above 5 MB.";
    }

    const errors = response.data?.errors ? Object.values(response.data.errors).flat() : [];
    return errors.length ? errors.join(' ') : response.data?.message || `Server error (HTTP ${response.status}).`;
}

function isRetryable(response) {
    return response.status === 408 || response.status === 429 || response.status >= 500;
}

const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

function waitForNetwork() {
    return navigator.onLine ? Promise.resolve() : new Promise((resolve) => window.addEventListener('online', resolve, { once: true }));
}

/**
 * Runs a request until it gets an answer that isn't a temporary failure, waiting between attempts.
 */
async function withRetries(progress, attempt) {
    for (let failures = 0, interrupted = false; ; ) {
        let problem;
        try {
            const response = await attempt();
            if (!isRetryable(response)) {
                if (interrupted) {
                    progress.status('');
                }
                return response;
            }
            problem = responseError(response);
        } catch (error) {
            problem = error.message;
        }
        problem = problem.replace(/\.?$/, '.');

        interrupted = true;
        if (!navigator.onLine) {
            progress.status('Offline. Waiting for the connection to come back…');
            await waitForNetwork();
            continue;
        }

        if (failures >= RETRY_DELAYS.length) {
            throw new FatalUploadError(`${problem} Stopped after ${failures} retries.`);
        }

        const delay = RETRY_DELAYS[failures++];
        progress.status(`${problem} Retrying in ${delay}s (${failures} of ${RETRY_DELAYS.length})…`, true);
        await sleep(delay * 1000);
        progress.status('Retrying…');
    }
}

async function sha256Hex(blob) {
    const digest = await crypto.subtle.digest('SHA-256', await blob.arrayBuffer());
    return Array.from(new Uint8Array(digest), (byte) => byte.toString(16).padStart(2, '0')).join('');
}

// crypto.subtle only exists on HTTPS pages and localhost; without it chunks are sent unchecked
const canChecksum = !!globalThis.crypto?.subtle;

/**
 * Uploads one file chunk by chunk and resolves with its upload id once the server has all of it.
 */
async function uploadFile(file, progress) {
    const start = await withRetries(progress, () =>
        sendJson('POST', form.dataset.startUrl, {
            filename: file.name,
            size: file.size,
            last_modified: file.lastModified,
            patchline: form.elements.patchline.value,
        }),
    );
    if (start.status !== 200) {
        throw new FatalUploadError(responseError(start));
    }

    const { id, chunk_size: chunkSize } = start.data;
    const chunkUrl = form.dataset.chunkUrl.replace('__UPLOAD__', id);
    let received = start.data.received;

    if (received > 0 && received < file.size) {
        progress.status(`Resuming from ${formatBytes(received)}.`);
    }
    progress.update(received);

    while (received < file.size) {
        const chunk = file.slice(received, received + chunkSize);
        const checksum = canChecksum ? await sha256Hex(chunk) : null;
        const offset = received;

        const response = await withRetries(progress, async () => {
            const response = await send('PUT', `${chunkUrl}?offset=${offset}`, {
                body: chunk,
                headers: {
                    'Content-Type': 'application/octet-stream',
                    ...(checksum ? { 'X-Chunk-Sha256': checksum } : {}),
                },
                onProgress: (loaded) => progress.update(offset + loaded),
            });

            // The chunk arrived damaged: send it again, counting it as a failed attempt
            if (response.status === 422 && response.data?.damaged) {
                return { ...response, status: 500 };
            }
            return response;
        });

        if (response.status === 200 || response.status === 409) {
            // 409: the server has a different amount than expected (an earlier attempt did arrive), so continue from there
            received = response.data.received;
            progress.update(received);
            continue;
        }

        throw new FatalUploadError(responseError(response));
    }

    progress.done();
    return id;
}

// ---- Submit -------------------------------------------------------------------------------------

function setBusy(busy) {
    uploading = busy;
    submitButton.disabled = busy;
    submitButton.classList.toggle('opacity-50', busy);
    document.getElementById('addFileInput')?.toggleAttribute('disabled', busy);
    document.getElementById('addFolderButton')?.toggleAttribute('disabled', busy);
    for (const element of container.querySelectorAll('input, select, button')) {
        element.disabled = busy;
    }
}

form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (uploading) {
        return;
    }

    const rows = Array.from(container.querySelectorAll('.file-row'), (row) => ({
        element: row,
        file: row.querySelector('input[name="files[]"]').files[0],
        gamePath: row.querySelector('input[name="game_path[]"]').value,
        action: row.querySelector('select[name="file_action[]"]').value,
        modName: row.querySelector('input[name="game_mod_name[]"]')?.value ?? null,
        modDescription: row.querySelector('input[name="game_mod_description[]"]')?.value ?? null,
    }));

    setBusy(true);
    progressList.replaceChildren(overallStatus);
    progressList.classList.remove('hidden');
    overallStatus.classList.replace('text-red-400', 'text-white');

    const items = rows.map((row) => createProgressItem(row.element, row.file));
    let current = null;

    try {
        const uploadIds = [];
        for (const [index, row] of rows.entries()) {
            current = items[index];
            current.start();
            overallStatus.textContent = `Uploading ${index + 1} of ${rows.length}…`;
            uploadIds.push(await uploadFile(row.file, current));
        }
        current = null;

        overallStatus.textContent = 'Uploaded. Publishing to the launcher…';
        const commit = await sendJson('POST', form.action, {
            patchline: form.elements.patchline.value,
            is_additional: form.elements.is_additional.value,
            uploads: uploadIds,
            game_path: rows.map((row) => row.gamePath),
            file_action: rows.map((row) => row.action),
            game_mod_name: rows.map((row) => row.modName),
            game_mod_description: rows.map((row) => row.modDescription),
        });

        if (commit.status !== 200) {
            throw new FatalUploadError(responseError(commit));
        }

        uploading = false;
        window.location.href = commit.data.redirect;
    } catch (error) {
        current?.failed();
        current?.status(error.message, true);
        overallStatus.textContent = current
            ? 'The upload stopped. Press "Upload and publish" again to continue where it left off.'
            : error.message;
        overallStatus.classList.replace('text-white', 'text-red-400');
        setBusy(false);
    }
});
