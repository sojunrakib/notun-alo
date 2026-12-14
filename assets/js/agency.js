document.querySelectorAll('.cancellation-form').forEach(form => {
    const reason = form.querySelector('[name="reason_code"]');
    const details = form.querySelector('[name="reason_details"]');
    const hint = form.querySelector('[data-details-hint]');
    reason.addEventListener('change', () => {
        details.required = reason.value === 'other';
        hint.textContent = details.required ? 'required for Other' : 'optional · required for Other';
    });
});

document.querySelectorAll('.agent-cancel').forEach(panel => {
    panel.addEventListener('toggle', () => {
        if (panel.open) document.querySelectorAll('.agent-cancel[open]').forEach(other => {
            if (other !== panel) other.open = false;
        });
    });
});

document.querySelectorAll('.plastic-review__form').forEach(form => {
    const transparent = form.querySelector('[name="transparent_count"]');
    const colored = form.querySelector('[name="colored_count"]');
    const preview = form.querySelector('[data-points-preview] strong');
    const updatePoints = () => {
        const total = (Number.parseInt(transparent.value, 10) || 0) * 5 + (Number.parseInt(colored.value, 10) || 0) * 3;
        preview.textContent = `${total} points`;
    };
    transparent.addEventListener('input', updatePoints);
    colored.addEventListener('input', updatePoints);
});

document.querySelectorAll('.plastic-upload-form').forEach(form => {
    const input = form.querySelector('[type="file"]');
    const previews = form.querySelector('.agent-selected-photos');
    let objectUrls = [];
    const clearUrls = () => { objectUrls.forEach(url => URL.revokeObjectURL(url)); objectUrls = []; };
    input.addEventListener('change', () => {
        clearUrls();
        previews.replaceChildren();
        const files = Array.from(input.files || []);
        const error = files.length > 8 ? 'Choose up to 8 photos.'
            : files.some(file => file.size > 5 * 1024 * 1024) ? 'Each photo must be under 5 MB.'
            : files.reduce((total, file) => total + file.size, 0) > 30 * 1024 * 1024 ? 'Total upload must be under 30 MB.' : '';
        input.setCustomValidity(error);
        if (error) {
            const message = document.createElement('p');
            message.textContent = error;
            previews.append(message);
            return;
        }
        files.forEach(file => {
            const url = URL.createObjectURL(file);
            objectUrls.push(url);
            const image = document.createElement('img');
            image.src = url;
            image.alt = file.name;
            previews.append(image);
        });
    });
    window.addEventListener('pagehide', clearUrls);
});

const photoDialog = document.querySelector('.agent-photo-dialog');
if (photoDialog) {
    const image = photoDialog.querySelector('img');
    document.querySelectorAll('[data-photo-src]').forEach(button => {
        button.addEventListener('click', () => {
            image.src = button.dataset.photoSrc;
            image.alt = button.querySelector('img').alt;
            photoDialog.showModal();
        });
    });
    photoDialog.querySelector('.agent-dialog-close').addEventListener('click', () => photoDialog.close());
    photoDialog.addEventListener('click', event => { if (event.target === photoDialog) photoDialog.close(); });
    photoDialog.addEventListener('close', () => image.removeAttribute('src'));
}
