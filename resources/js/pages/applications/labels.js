export const statuses = {
    draft: 'Draft',
    submitted: 'Awaiting screening',
    intake_information_needed: 'Intake information needed',
    under_review: 'Under review',
    review_information_needed: 'Revisions requested',
    exempt_determination: 'Exempt determination',
    approved: 'Approved',
    conditional_approval: 'Conditional approval',
    deferred: 'Deferred',
    not_approved: 'Not approved',
};

export const pathways = {
    exempt: 'Exempt',
    expedited: 'Expedited',
    full_committee: 'Full committee',
};

export const options = (labels) => Object.entries(labels).map(([value, label]) => ({ value, label }));

export const documentsField = {
    name: 'documents',
    type: 'file',
    multiple: true,
    accept: '.pdf,.docx',
    helper: 'Up to five PDF or DOCX files, 8 MB each.',
};
