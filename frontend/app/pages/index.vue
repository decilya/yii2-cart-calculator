<script setup lang="ts">
import type { ApiError, CartCalculation, CartRequest } from '~/types/cart'

const form = ref<CartRequest>({
    lines: [{ sku: 'WHEY-1KG', quantity: 1 }],
    registered: true,
    promo_code: 'WINTER10',
    delivery_type: 'standard'
})

function extractMessage(error: unknown): string {
    const data = (error as { data?: ApiError } | null)?.data
    return data?.error?.message ?? 'Не удалось рассчитать корзину'
}

const { data: initialData, error: initialError } = await useFetch<CartCalculation>(
    '/api/v1/cart/calculation',
    { method: 'POST', body: form, watch: false }
)

const calculation = ref<CartCalculation | null>(initialData.value ?? null)
const errorMessage = ref<string | null>(
    initialError.value ? extractMessage(initialError.value) : null
)
const pending = ref(false)

async function recalculate(): Promise<void> {
    pending.value = true
    errorMessage.value = null
    try {
        calculation.value = await $fetch<CartCalculation>('/api/v1/cart/calculation', {
            method: 'POST',
            body: form.value
        })
    } catch (error) {
        errorMessage.value = extractMessage(error)
        calculation.value = null
    } finally {
        pending.value = false
    }
}

function addLine(): void {
    form.value.lines.push({ sku: '', quantity: 1 })
}
</script>

<template>
    <main class="container">
        <h1>Корзина Dancecolor</h1>

        <section class="form-section">
            <div v-for="(line, i) in form.lines" :key="i" class="line-row">
                <input v-model="line.sku" placeholder="SKU" class="input" />
                <input v-model.number="line.quantity" type="number" min="1" max="999" class="input small" />
            </div>
            <button type="button" class="button secondary" @click="addLine">Добавить строку</button>

            <div class="form-row">
                <label class="checkbox-label">
                    <input v-model="form.registered" type="checkbox" />
                    зарегистрирован
                </label>
                <input v-model="form.promo_code" placeholder="промокод" class="input" />
                <select v-model="form.delivery_type" class="input">
                    <option value="standard">standard</option>
                    <option value="express">express</option>
                </select>
            </div>

            <button type="button" class="button primary" :disabled="pending" @click="recalculate">
                {{ pending ? 'Считаю...' : 'Рассчитать' }}
            </button>
        </section>

        <p v-if="errorMessage" class="error">{{ errorMessage }}</p>

        <p v-if="form.promo_code && calculation && !calculation.promo_code_applied" class="warning">
            Промокод «{{ form.promo_code }}» принят, но не применился: у товаров уже есть скидка категории.
        </p>

        <section v-if="calculation" class="result-section">
            <table class="result-table">
                <thead>
                <tr>
                    <th>SKU</th>
                    <th>Название</th>
                    <th>Кол-во</th>
                    <th>Скидка</th>
                    <th>Итого</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                <tr v-for="(line, i) in calculation.lines" :key="i">
                    <td>{{ line.sku }}</td>
                    <td>{{ line.title }}</td>
                    <td>{{ line.quantity }}</td>
                    <td>{{ line.discount_percent }}%</td>
                    <td>{{ line.total }}</td>
                    <td v-if="line.is_gift" class="gift">подарок</td>
                    <td v-else></td>
                </tr>
                </tbody>
            </table>

            <div class="totals">
                <p>Товары: <strong>{{ calculation.goods_total }}</strong></p>
                <p>Скидка: <strong>{{ calculation.discount_total }}</strong></p>
                <p>Доставка: <strong>{{ calculation.delivery_price }}</strong></p>
                <p class="grand-total">Итого: <strong>{{ calculation.grand_total }}</strong></p>
            </div>

            <div class="payments">
                <h3>Платежи</h3>
                <ul>
                    <li v-for="p in calculation.payments" :key="p.legal_entity_id">
                        {{ p.legal_entity_id }}: <strong>{{ p.amount }}</strong>
                    </li>
                </ul>
            </div>
        </section>
    </main>
</template>
