<script setup lang="ts">
/**
 * Formulario de la página "Acerca" (título, historia, hashtag y fotos).
 */
import { computed } from 'vue';

import ImageGallery from '@/components/admin/ImageGallery.vue';

export interface AboutImageForm {
    id: number | null;
    image: string | null;
    file: File | null;
    preview: string | null;
    sort_order: number;
    is_active: boolean;
    isNew: boolean;
}

interface AboutForm {
    about_title: string;
    about_text: string;
    about_hashtag: string;
    about_images: AboutImageForm[];
}

const props = withDefaults(
    defineProps<{
        form: AboutForm;
        getError: (key: string) => string | undefined;
        getFieldClass: (key: string) => string;
        heading?: string;
        description?: string;
        defaultTitle?: string;
    }>(),
    {
        heading: 'Acerca de Sonríe Corriendo',
        description:
            'Cuenta cómo nace el concepto, quiénes son y qué los mueve. Agrega fotos: la primera se muestra más grande.',
        defaultTitle: '¿Quiénes somos?',
    },
);

/** Primer error de las fotos (general o de algún archivo). */
const imageError = computed(
    () =>
        props.getError('about_images') ??
        props.form.about_images
            .map((_, index) => props.getError(`about_images.${index}.file`))
            .find(Boolean),
);
</script>

<template>
    <section class="about-form">
        <div class="about-form__header">
            <h2>{{ props.heading }}</h2>

            <p>{{ props.description }}</p>
        </div>

        <div class="about-form__form-grid">
            <div class="about-form__field">
                <label class="about-form__label" for="about_title">
                    Título de la sección
                </label>

                <input
                    id="about_title"
                    v-model="props.form.about_title"
                    type="text"
                    maxlength="255"
                    :class="props.getFieldClass('about_title')"
                    :placeholder="props.defaultTitle"
                />

                <p class="about-form__help">
                    Si lo dejas vacío se usa «{{ props.defaultTitle }}».
                </p>

                <p v-if="props.getError('about_title')" class="about-form__error">
                    {{ props.getError('about_title') }}
                </p>
            </div>

            <div class="about-form__field">
                <label class="about-form__label" for="about_hashtag">
                    Hashtag
                </label>

                <input
                    id="about_hashtag"
                    v-model="props.form.about_hashtag"
                    type="text"
                    maxlength="100"
                    :class="props.getFieldClass('about_hashtag')"
                    placeholder="#SonríeCorriendo"
                />

                <p v-if="props.getError('about_hashtag')" class="about-form__error">
                    {{ props.getError('about_hashtag') }}
                </p>
            </div>

            <div class="about-form__field about-form__field--full">
                <label class="about-form__label" for="about_text">
                    Historia
                </label>

                <textarea
                    id="about_text"
                    v-model="props.form.about_text"
                    rows="8"
                    maxlength="10000"
                    :class="[props.getFieldClass('about_text'), 'about-form__textarea']"
                    placeholder="Cuenta cómo y por qué nació…"
                ></textarea>

                <p class="about-form__help">
                    Deja una línea en blanco para separar párrafos.
                </p>

                <p v-if="props.getError('about_text')" class="about-form__error">
                    {{ props.getError('about_text') }}
                </p>
            </div>

            <div class="about-form__field about-form__field--full">
                <ImageGallery
                    v-model="props.form.about_images"
                    label="Fotos de la historia"
                    hint="JPG, PNG o WEBP (máx. 10 MB c/u). Arrástralas para cambiar el orden; la primera se muestra más grande."
                    accept="image/jpeg,image/png,image/webp,image/jpg"
                    :max-images="30"
                    :max-size="10"
                />

                <p v-if="imageError" class="about-form__error">
                    {{ imageError }}
                </p>
            </div>
        </div>
    </section>
</template>

<style scoped>
.about-form {
    width: 100%;
}

.about-form__header {
    margin-bottom: 26px;
}

.about-form__header h2 {
    margin: 0;
    color: var(--sc-page-text);
    font-size: 16px;
    font-weight: 700;
    letter-spacing: -0.01em;
}

.about-form__header p {
    margin: 6px 0 0;
    color: var(--sc-page-text-secondary);
    font-size: 12px;
    line-height: 1.5;
}

.about-form__form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    column-gap: 20px;
}

.about-form__field {
    min-width: 0;
    margin-bottom: 22px;
}

.about-form__field--full {
    grid-column: 1 / -1;
}

.about-form__label {
    display: block;
    margin-bottom: 8px;
    color: var(--sc-page-text);
    font-size: 13px;
    font-weight: 650;
}

.about-form__textarea {
    min-height: 170px;
    padding-top: 10px;
    padding-bottom: 10px;
    resize: vertical;
    line-height: 1.55;
}

.about-form__help {
    margin: 7px 0 0;
    color: #8b9ba6;
    font-size: 11px;
    line-height: 1.45;
}

.about-form__error {
    margin: 6px 0 0;
    color: #d95c4f;
    font-size: 11px;
    line-height: 1.4;
}

@media (max-width: 900px) {
    .about-form__form-grid {
        grid-template-columns: 1fr;
    }

    .about-form__field--full {
        grid-column: auto;
    }
}
</style>
