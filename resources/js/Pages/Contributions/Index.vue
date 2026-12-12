<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { formatCents } from '@/money';
import { Head, Link } from '@inertiajs/vue3';

defineProps({
    contributions: { type: Array, required: true },
});
</script>

<template>
    <Head title="My contributions" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">My contributions</h2>
        </template>

        <div class="py-12">
            <div class="mx-auto max-w-4xl bg-white p-6 shadow sm:rounded-lg">
                <p v-if="contributions.length === 0" class="text-gray-600">You have no contributions yet.</p>

                <table v-else class="w-full text-left text-sm">
                    <thead class="border-b text-gray-500">
                        <tr>
                            <th class="py-2">Date</th>
                            <th class="py-2">Pool</th>
                            <th class="py-2 text-right">Amount</th>
                            <th class="py-2">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="c in contributions" :key="c.reference" class="border-b last:border-0">
                            <td class="py-2">
                                <Link :href="route('contributions.show', c.reference)" class="underline">{{ c.date }}</Link>
                            </td>
                            <td class="py-2">{{ c.pool_name }}</td>
                            <td class="py-2 text-right">{{ formatCents(c.amount_cents) }}</td>
                            <td class="py-2 capitalize">{{ c.status }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
