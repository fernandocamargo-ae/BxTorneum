/**
 * Phone photos weigh several MB and the server takes up to 2 MB, so the picture is
 * scaled down in the browser before it is uploaded. Anything that cannot be decoded
 * here is sent as it is and the server decides.
 */
export async function shrinkImage(file, { maxSide = 1600, quality = 0.82 } = {}) {
    if (typeof createImageBitmap !== 'function') return file;

    try {
        const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
        const scale = Math.min(1, maxSide / Math.max(bitmap.width, bitmap.height));
        const width = Math.round(bitmap.width * scale);
        const height = Math.round(bitmap.height * scale);

        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;
        const context = canvas.getContext('2d');
        if (!context) return file;

        context.drawImage(bitmap, 0, 0, width, height);
        bitmap.close?.();

        const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality));
        if (!blob || blob.size >= file.size) return file;

        return new File([blob], 'comprobante.jpg', { type: 'image/jpeg' });
    } catch {
        return file;
    }
}
