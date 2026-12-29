import { Controller } from '@hotwired/stimulus';

const JOURNEE = 480;

/* stimulusFetch: 'lazy' */
export default class extends Controller {
    static targets = ['minutes', 'affichage'];

    ajouter({ params }) {
        this.regler(Math.max(30, Number(this.minutesTarget.value) + params.pas));
    }

    choisir({ params }) {
        this.regler(params.minutes);
    }

    regler(minutes) {
        this.minutesTarget.value = minutes;
        this.affichageTarget.textContent = this.formater(minutes);
    }

    /** Même format que App\Service\Format::duree(). */
    formater(minutes) {
        if (minutes >= JOURNEE && minutes % JOURNEE === 0) {
            return minutes === JOURNEE ? '1 journée' : `${minutes / JOURNEE} jours`;
        }

        const heures = Math.floor(minutes / 60);
        const reste = minutes % 60;

        if (heures === 0) {
            return `${reste} min`;
        }

        return reste === 0 ? `${heures} h` : `${heures} h ${String(reste).padStart(2, '0')}`;
    }
}
