export interface CartLineResult {
    sku: string
    title: string
    unit_price: string
    quantity: number
    base: string
    discount_percent: string
    discount: string
    total: string
    is_gift: boolean
}

export interface Payment {
    legal_entity_id: string
    amount: string
}

export interface CartCalculation {
    lines: CartLineResult[]
    goods_total: string
    discount_total: string
    delivery_price: string
    gift_included: boolean
    grand_total: string
    payments: Payment[]
}

export interface ApiError {
    error: { code: string; message: string }
}

export interface CartRequest {
    lines: { sku: string; quantity: number }[]
    registered: boolean
    promo_code: string | null
    delivery_type: 'standard' | 'express'
}
