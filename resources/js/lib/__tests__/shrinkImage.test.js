import { describe, it, expect, vi, afterEach } from 'vitest';
import { shrinkImage } from '../shrinkImage';

const photo = () => new File([new Uint8Array(3_000_000)], 'IMG_2041.HEIC.jpg', { type: 'image/jpeg' });

describe('shrinkImage', () => {
    afterEach(() => {
        vi.unstubAllGlobals();
        vi.restoreAllMocks();
    });

    it('keeps the original when the browser cannot decode pictures', async () => {
        vi.stubGlobal('createImageBitmap', undefined);
        const file = photo();

        expect(await shrinkImage(file)).toBe(file);
    });

    it('scales a phone photo down to 1600 px on its long side as a JPEG', async () => {
        const close = vi.fn();
        vi.stubGlobal('createImageBitmap', vi.fn(async () => ({ width: 3000, height: 4000, close })));
        const drawImage = vi.fn();
        vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue({ drawImage });
        vi.spyOn(HTMLCanvasElement.prototype, 'toBlob').mockImplementation(function (done, type) {
            done(new Blob([new Uint8Array(300_000)], { type }));
        });

        const result = await shrinkImage(photo());

        expect(drawImage).toHaveBeenCalledWith(expect.anything(), 0, 0, 1200, 1600);
        expect(result).toBeInstanceOf(File);
        expect(result.type).toBe('image/jpeg');
        expect(result.name).toBe('comprobante.jpg');
        expect(result.size).toBe(300_000);
        expect(close).toHaveBeenCalled();
    });

    it('keeps the original when the picture cannot be read', async () => {
        vi.stubGlobal('createImageBitmap', vi.fn(async () => {
            throw new Error('formato no soportado');
        }));
        const file = photo();

        expect(await shrinkImage(file)).toBe(file);
    });
});
