<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { formatCents } from '@/money';
import { Head, Link } from '@inertiajs/vue3';

defineProps({
    contribution: { type: Object, required: true },
});
</script>

<template>
    <Head title="Contribution" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">Contribution</h2>
        </template>

        <div class="py-12">
            <div class="mx-auto max-w-xl space-y-2 bg-white p-6 shadow sm:rounded-lg">
                <p><span class="text-gray-500">Pool:</span> {{ contribution.pool_name }}</p>
                <p><span class="text-gray-500">Amount:</span> {{ formatCents(contribution.amount_cents) }}</p>
                <p><span class="text-gray-500">Date:</span> {{ contribution.date }}</p>
                <p><span class="text-gray-500">Status:</span> <span class="capitalize">{{ contribution.status }}</span></p>
                <Link :href="route('contributions.index')" class="inline-block pt-4 underline">Back</Link>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
