import { getAuthStrategy, shRepo } from '@iankibetsh/sh-core';

export function visibleFields(steps, answers) {
    const visible = new Set();
    for (const { fields } of steps) {
        for (const field of fields) {
            const condition = field.when;
            if (!condition || (visible.has(condition.field) && [answers[condition.field]].flat().includes(condition.value))) {
                visible.add(field.key);
            }
        }
    }
    return visible;
}

export function answerText(value) {
    return Array.isArray(value) ? value.join(', ') : value ?? '';
}

export async function downloadDocument(applicationId, file) {
    try {
        const response = await fetch(`/ethics-documents/${applicationId}/${file.id}`, {
            headers: { Authorization: `Bearer ${getAuthStrategy().getToken()}`, Accept: 'application/json' },
            cache: 'no-store',
        });
        if (!response.ok) throw new Error('Download failed');

        const url = URL.createObjectURL(await response.blob());
        const link = document.createElement('a');
        link.href = url;
        link.download = file.name;
        link.click();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch {
        shRepo.showToast('Unable to download the document.', 'error');
    }
}
