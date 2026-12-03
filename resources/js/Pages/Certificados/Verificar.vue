<script setup>
/**
 * Verificación pública de certificados (sin iniciar sesión).
 * Llega aquí quien escanea el QR del certificado o escribe su código.
 */
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    codigo: { type: String, default: '' },
    resultado: { type: Object, default: null },
});

const codigoEscrito = ref(props.codigo);

const verificar = () => {
    const codigo = codigoEscrito.value.trim().toUpperCase();
    if (codigo.length >= 4) router.get(route('certificados.verificar', codigo));
};
</script>

<template>
    <Head title="Verificar certificado" />

    <div class="min-h-screen bg-gradient-to-br from-sky-50 via-white to-indigo-50 px-4 py-10">
        <div class="mx-auto max-w-2xl">
            <div class="mb-8 text-center">
                <img src="/images/certificado/logo-umariana-acreditada.png" alt="Universidad Mariana - Acreditada en Alta Calidad" class="mx-auto h-20 w-auto" />
                <h1 class="mt-4 text-2xl font-bold text-gray-900">Verificación de certificados</h1>
                <p class="mt-1 text-sm text-gray-600">Sistema de Gestión de Semilleros de Investigación</p>
            </div>

            <form @submit.prevent="verificar" class="flex flex-col gap-2 rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:flex-row">
                <label for="codigo" class="sr-only">Código del certificado</label>
                <input
                    id="codigo"
                    v-model="codigoEscrito"
                    type="text"
                    maxlength="64"
                    placeholder="Escribe el código, p. ej. CERT-692D…"
                    class="flex-1 rounded-lg border-gray-300 font-mono text-sm uppercase focus:border-blue-500 focus:ring-blue-500"
                />
                <button type="submit" class="rounded-lg bg-[#004E9D] px-5 py-2 text-sm font-semibold text-white hover:bg-blue-800">
                    Verificar
                </button>
            </form>

            <!-- Resultado -->
            <div v-if="resultado && resultado.encontrado === false" class="mt-6 rounded-xl border border-red-200 bg-red-50 p-6 text-center">
                <p class="text-lg font-semibold text-red-800">No existe ningún certificado con el código {{ codigo }}</p>
                <p class="mt-1 text-sm text-red-700">Revisa que lo hayas escrito igual que en el documento.</p>
            </div>

            <div v-else-if="resultado" class="mt-6 overflow-hidden rounded-xl border bg-white shadow-sm"
                 :class="resultado.valido ? 'border-emerald-200' : 'border-amber-300'">
                <div class="flex items-center gap-3 px-6 py-4" :class="resultado.valido ? 'bg-emerald-50' : 'bg-amber-50'">
                    <span class="flex h-10 w-10 items-center justify-center rounded-full text-lg font-bold text-white"
                          :class="resultado.valido ? 'bg-emerald-600' : 'bg-amber-500'">
                        {{ resultado.valido ? '✓' : '!' }}
                    </span>
                    <div>
                        <p class="font-semibold" :class="resultado.valido ? 'text-emerald-900' : 'text-amber-900'">
                            {{ resultado.valido ? 'Certificado auténtico y vigente' : `Certificado ${resultado.estado.toLowerCase()}` }}
                        </p>
                        <p class="text-xs text-gray-600">Emitido por la Universidad Mariana</p>
                    </div>
                </div>
                <dl class="divide-y divide-gray-100 px-6 text-sm">
                    <div class="grid grid-cols-3 gap-2 py-3"><dt class="text-gray-500">Otorgado a</dt><dd class="col-span-2 font-semibold text-gray-900">{{ resultado.titular }}</dd></div>
                    <div class="grid grid-cols-3 gap-2 py-3"><dt class="text-gray-500">Tipo</dt><dd class="col-span-2 text-gray-900">{{ resultado.tipo }}</dd></div>
                    <div class="grid grid-cols-3 gap-2 py-3"><dt class="text-gray-500">Concepto</dt><dd class="col-span-2 text-gray-900">{{ resultado.titulo }}</dd></div>
                    <div v-if="resultado.evento" class="grid grid-cols-3 gap-2 py-3"><dt class="text-gray-500">Evento</dt><dd class="col-span-2 text-gray-900">{{ resultado.evento }}</dd></div>
                    <div class="grid grid-cols-3 gap-2 py-3"><dt class="text-gray-500">Fecha de emisión</dt><dd class="col-span-2 text-gray-900">{{ resultado.fecha_emision }}</dd></div>
                    <div class="grid grid-cols-3 gap-2 py-3"><dt class="text-gray-500">Código</dt><dd class="col-span-2 font-mono text-gray-900">{{ resultado.codigo }}</dd></div>
                </dl>
            </div>

            <p class="mt-8 text-center text-xs text-gray-500">Universidad Mariana · San Juan de Pasto, Nariño</p>
        </div>
    </div>
</template>
