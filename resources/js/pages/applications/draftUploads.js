import { shApis } from '@iankibetsh/sh-core';
import { computed, ref } from 'vue';

const MAX_SIZE = 8 * 1024 * 1024;
const attempts = 4;
const delay = milliseconds => new Promise(resolve => setTimeout(resolve, milliseconds));
const activeStates = new Set(['queued', 'uploading', 'retrying']);

function failureMessage(error) {
    return Object.values(error.response?.data?.errors ?? {})[0]?.[0]
        ?? error.response?.data?.message
        ?? error.userMessage
        ?? 'Connection interrupted. Retry to continue the upload.';
}

async function fingerprint(file) {
    if (!globalThis.crypto?.subtle) {
        throw { userMessage: 'Open this portal over HTTPS to upload documents.' };
    }

    const hash = await crypto.subtle.digest('SHA-256', await file.arrayBuffer());
    return Array.from(new Uint8Array(hash), byte => byte.toString(16).padStart(2, '0')).join('');
}

export function useDraftUploads(applicationId, onComplete) {
    const jobs = ref([]);
    const pending = ref([]);
    const working = computed(() => jobs.value.some(job => activeStates.has(job.state)));
    let running = false;
    let serial = 0;

    async function post(action, args, data = {}, configuration) {
        const params = [applicationId, ...args].map((value, index) => `params[${index}]=${encodeURIComponent(value)}`).join('&');
        const { data: result } = await shApis.doPost(`streamline?stream=ethics/uploads&action=${action}&${params}`, data, { timeout: 30000, ...configuration });
        return result;
    }

    async function withRetries(job, send) {
        for (let attempt = 0; ; attempt++) {
            job.state = 'uploading';
            try {
                return await send();
            } catch (error) {
                const status = error.response?.status;
                const retryable = !status || [408, 425, 429].includes(status) || status >= 500;
                if (!retryable || attempt + 1 >= attempts) throw error;

                job.state = 'retrying';
                await delay(700 * 2 ** attempt);
            }
        }
    }

    function dequeue(job) {
        jobs.value = jobs.value.filter(item => item.id !== job.id);
    }

    async function run(job) {
        const { file, key } = job;
        job.state = 'uploading';
        job.error = '';

        const sha256 = await fingerprint(file);
        let result = await withRetries(job, () => post('start', [key], { name: file.name, size: file.size, sha256 }));
        job.uploadId = result.upload_id;
        while (!result.document && result.next_chunk * result.chunk_size < file.size) {
            const index = result.next_chunk;
            const start = index * result.chunk_size;
            const chunk = file.slice(start, start + result.chunk_size);
            const body = new FormData();
            body.append('index', String(index));
            body.append('chunk', chunk, 'chunk');

            job.progress = Math.round(start / file.size * 100);
            result = await withRetries(job, () => post('chunk', [job.uploadId], body, {
                onUploadProgress: ({ loaded, total }) => {
                    const sent = total ? Math.min(1, loaded / total) * chunk.size : Math.min(chunk.size, loaded);
                    job.progress = Math.min(99, Math.round((start + sent) / file.size * 100));
                },
            }));
        }

        job.progress = 100;
        if (!result.document) result = await withRetries(job, () => post('complete', [job.uploadId]));

        onComplete(result.document);
        pending.value = pending.value.filter(item => item.id !== job.uploadId);
        jobs.value = jobs.value.filter(item => item.id === job.id || item.uploadId !== job.uploadId);
        dequeue(job);
    }

    async function processQueue() {
        if (running) return;
        running = true;
        try {
            let job;
            while ((job = jobs.value.find(item => item.state === 'queued'))) {
                try {
                    await run(job);
                } catch (error) {
                    job.error = failureMessage(error);
                    job.state = 'failed';
                }
            }
        } finally {
            running = false;
        }
    }

    function enqueue(key, files, slots) {
        const messages = [];
        for (const file of files) {
            if (!/\.(pdf|docx)$/i.test(file.name)) {
                messages.push(`${file.name} must be a PDF or DOCX file.`);
            } else if (file.size < 1 || file.size > MAX_SIZE) {
                messages.push(`${file.name} must be between 1 byte and 8 MB.`);
            } else if (file.name.length > 240) {
                messages.push(`${file.name} has a filename longer than 240 characters.`);
            } else if (slots <= 0) {
                messages.push(`There is no room for ${file.name} in this attachment slot.`);
            } else {
                const failed = jobs.value.find(job => job.key === key && job.state === 'failed'
                    && job.file.name === file.name && job.file.size === file.size);
                if (failed) dequeue(failed);

                jobs.value.push({ id: ++serial, key, file, state: 'queued', progress: 0 });
                slots--;
            }
        }
        void processQueue();
        return messages;
    }

    function retry(job) {
        job.state = 'queued';
        void processQueue();
    }

    async function discard(uploadId) {
        if (!uploadId) return;
        const result = await post('discard', [uploadId]);
        if (result.document) onComplete(result.document);
        pending.value = pending.value.filter(item => item.id !== uploadId);
    }

    async function remove(job) {
        job.state = 'removing';
        try {
            await discard(job.uploadId);
            dequeue(job);
        } catch (error) {
            job.state = 'failed';
            job.error = failureMessage(error);
        }
    }

    return { jobs, pending, working, enqueue, retry, remove, discard };
}
