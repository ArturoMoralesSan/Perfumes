import { router } from '@inertiajs/vue3';
import Swal from 'sweetalert2';

/** Pide el motivo y envía la cancelación (o la solicitud, si quien la pide no puede aprobar). */
export const askCancellation = async (url: string, what: string, direct: boolean, effect: string): Promise<void> => {
    const result = await Swal.fire({
        title: direct ? `¿Cancelar ${what}?` : `Solicitar cancelar ${what}`,
        text: direct ? effect : `Se enviará una solicitud al SuperAdmin. Al aprobarse: ${effect.charAt(0).toLowerCase()}${effect.slice(1)}`,
        input: 'textarea',
        inputPlaceholder: 'Motivo de la cancelación',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: direct ? 'Confirmar cancelación' : 'Enviar solicitud',
        cancelButtonText: 'Volver',
        confirmButtonColor: '#e83e4d',
        inputValidator: (value) => (value.trim().length < 5 ? 'Describe el motivo con al menos 5 caracteres.' : undefined),
    });

    if (result.isConfirmed) {
        router.post(
            url,
            { reason: result.value },
            {
                preserveScroll: true,
                onError: (errors) => void Swal.fire({ title: 'No se pudo cancelar', text: Object.values(errors)[0], icon: 'error' }),
            },
        );
    }
};
