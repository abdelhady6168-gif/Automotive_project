/**
 * Shows the chosen photograph before it is uploaded, with its size and width:
 *
 *   <input type="file" data-image-preview="#photo-preview">
 *   <figure id="photo-preview" hidden><img><figcaption></figcaption></figure>
 *
 * Only a convenience: the server checks the type, size and width again
 * (App\Http\Requests\Admin\VehicleImageRequest) and decides.
 */
export function initImagePreviews() {
    document.querySelectorAll('input[type=file][data-image-preview]').forEach((input) => {
        const figure = document.querySelector(input.dataset.imagePreview);
        if (!figure) return;
        const image = figure.querySelector('img');
        const caption = figure.querySelector('figcaption');
        let url = null;

        input.addEventListener('change', () => {
            if (url) URL.revokeObjectURL(url); // free the previous preview
            const file = input.files[0];
            if (!file) {
                figure.hidden = true;
                return;
            }

            url = URL.createObjectURL(file); // a temporary local address for the chosen file
            image.onload = () => {
                const megabytes = (file.size / 1024 / 1024).toFixed(1);
                caption.textContent = `${file.name} · ${image.naturalWidth} × ${image.naturalHeight} px · ${megabytes} MB`;
            };
            image.onerror = () => { caption.textContent = `${file.name} · not a readable image`; };
            image.src = url;
            figure.hidden = false;
        });
    });
}
