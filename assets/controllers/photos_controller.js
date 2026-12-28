import { Controller } from '@hotwired/stimulus';

const COTE_MAX = 1800;

/**
 * Réduit les photos dans le navigateur avant l'envoi. Une photo de téléphone dépasse la limite
 * habituelle de PHP (2 Mo) et contient souvent la position GPS, que le réencodage retire.
 */
export default class extends Controller {
    static targets = ['fichiers', 'etat'];
    static values = { max: { type: Number, default: 12 } };

    async envoyer(event) {
        if (this.pret || this.fichiersTarget.files.length === 0) {
            this.pret = false;

            return;
        }

        event.preventDefault();
        event.stopImmediatePropagation();
        const originaux = [...this.fichiersTarget.files];

        if (originaux.length > this.maxValue) {
            this.etatTarget.textContent = `Choisissez ${this.maxValue} photos au maximum.`;

            return;
        }

        const reduites = new DataTransfer();

        for (const [i, fichier] of originaux.entries()) {
            this.etatTarget.textContent = `Préparation de la photo ${i + 1} sur ${originaux.length}`;

            try {
                reduites.items.add(await this.reduire(fichier));
            } catch {
                this.etatTarget.textContent = `${fichier.name} ne peut pas être lue. Utilisez une image JPEG, PNG ou WebP.`;

                return;
            }
        }

        this.etatTarget.textContent = 'Envoi en cours';
        this.fichiersTarget.files = reduites.files;
        this.pret = true;
        this.element.requestSubmit();
    }

    async reduire(fichier) {
        const image = await createImageBitmap(fichier, { imageOrientation: 'from-image' });
        const echelle = Math.min(1, COTE_MAX / Math.max(image.width, image.height));
        const toile = document.createElement('canvas');
        toile.width = Math.round(image.width * echelle);
        toile.height = Math.round(image.height * echelle);
        const dessin = toile.getContext('2d');
        // Le JPEG n'a pas de transparence : sans fond blanc, elle deviendrait noire
        dessin.fillStyle = '#fff';
        dessin.fillRect(0, 0, toile.width, toile.height);
        dessin.drawImage(image, 0, 0, toile.width, toile.height);
        image.close();
        const blob = await new Promise((resolve, reject) => toile.toBlob((b) => (b ? resolve(b) : reject(new Error('Image illisible'))), 'image/jpeg', 0.82));

        return new File([blob], fichier.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' });
    }
}
