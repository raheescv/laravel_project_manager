<template>
    <div v-if="show" class="posx-modal-backdrop" aria-labelledby="modal-title" role="dialog" aria-modal="true"
        @click.self="close">
        <div class="posx-modal" style="max-width: 32rem" @click.stop>

            <div class="posx-modal-head">
                <h4 class="posx-modal-title">
                    <i class="fa fa-check-circle"></i>
                    <span>
                        Confirm Sale
                        <span class="posx-modal-sub">{{ customerName.name }}</span>
                    </span>
                </h4>
                <button type="button" class="posx-modal-close" @click="close" aria-label="Close">
                    <i class="fa fa-times"></i>
                </button>
            </div>

            <div class="posx-modal-body">
                <!-- Customer -->
                <div class="posx-section mb-3">
                    <div class="flex items-center gap-2.5">
                        <span class="posx-avatar"><i class="fa fa-user"></i></span>
                        <div class="min-w-0">
                            <div class="posx-ink text-xs font-extrabold truncate">{{ customerName.name }}</div>
                            <div class="posx-muted text-xs font-semibold">{{ customerName.mobile || 'No mobile number' }}</div>
                        </div>
                    </div>
                </div>

                <!-- Payment method -->
                <div class="mb-3">
                    <div class="flex items-center justify-between gap-2 mb-2">
                        <h6 class="posx-section-title mb-0">Payment Method</h6>
                        <label class="posx-check">
                            <input v-model="localSendToWhatsapp" type="checkbox">
                            <i class="fa fa-whatsapp"></i>
                            <span>WhatsApp</span>
                        </label>
                    </div>
                    <!-- The configured buttons lead; Credit and Custom share one narrower
                         column as half-height tiles, so the everyday methods stand out. -->
                    <div class="grid gap-1.5" :style="{ gridTemplateColumns: `repeat(${paymentButtons.length}, minmax(0, 1fr)) minmax(0, .85fr)` }">
                        <button v-for="(button, index) in paymentButtons" :key="button.id" type="button" class="posx-pay min-w-0"
                            :class="{ 'is-active': localPaymentMethod === button.id || (index === 0 && localPaymentMethod === '') }"
                            @click="$emit('update:paymentMethod', button.id)">
                            <i :class="`fa ${buttonIcon(button)}`"></i><span class="truncate max-w-full">{{ button.name }}</span>
                        </button>
                        <div class="posx-pay-stack">
                            <button type="button" class="posx-pay is-mini" :class="{ 'is-active': localPaymentMethod === 'credit' }"
                                @click="$emit('update:paymentMethod', 'credit')">
                                <i class="fa fa-file-text-o"></i><span>Credit</span>
                            </button>
                            <button type="button" class="posx-pay is-mini" :class="{ 'is-active': localPaymentMethod === 'custom' }"
                                @click="$emit('openCustomPayment')">
                                <i class="fa fa-cogs"></i><span>Custom</span>
                                <span v-if="localCustomPaymentCount > 0" class="posx-pay-count">{{ localCustomPaymentCount }}</span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Tip -->
                <div v-if="tipEnabled" class="mb-3">
                    <h6 class="posx-section-title">Add a Tip</h6>
                    <div class="grid grid-cols-5 gap-1.5">
                        <button v-for="percent in tipPercents" :key="percent" type="button" class="posx-pay is-mini min-w-0"
                            :class="{ 'is-active': isTipActive(percent) }" @click="pickTipPercent(percent)">
                            <span>{{ percent === 0 ? 'None' : `${percent}%` }}</span>
                        </button>
                        <button type="button" class="posx-pay is-mini min-w-0" :class="{ 'is-active': customTipOpen }"
                            @click="openCustomTip">
                            <span>Custom</span>
                        </button>
                    </div>
                    <input v-if="customTipOpen" ref="customTipInput" v-model="customTipValue" type="number" min="0"
                        step="0.01" inputmode="decimal" class="posx-field mt-1.5" placeholder="Enter tip amount"
                        aria-label="Tip amount" @input="$emit('update:tipAmount', customTipValue)">
                </div>

                <!-- Summary -->
                <div class="posx-section mb-3">
                    <h6 class="posx-section-title">Transaction Summary</h6>
                    <div class="posx-kv">
                        <span><i class="fa fa-shopping-cart"></i> Grand Total</span>
                        <span class="posx-amount">{{ formatNumber(grandTotal) }}</span>
                    </div>
                    <template v-if="tipAmount > 0">
                        <div class="posx-kv">
                            <span><i class="fa fa-heart-o"></i> Tip</span>
                            <span class="posx-amount-muted font-bold">{{ formatNumber(tipAmount) }}</span>
                        </div>
                        <div class="posx-kv">
                            <span><i class="fa fa-calculator"></i> Total to Pay</span>
                            <span class="posx-amount">{{ formatNumber(payableTotal) }}</span>
                        </div>
                    </template>
                    <div class="posx-kv">
                        <span><i class="fa fa-credit-card"></i> Paid Amount</span>
                        <span class="posx-amount-muted font-bold">{{ formatNumber(paidAmount) }}</span>
                    </div>
                    <div class="posx-kv">
                        <span><i :class="`fa ${balanceIcon}`"></i> {{ balanceText }}</span>
                        <span class="font-bold" :class="balanceTone">{{ formatNumber(Math.abs(balanceAmount)) }}</span>
                    </div>
                </div>

                <!-- Custom payment breakdown -->
                <div v-if="paymentMethods" class="posx-section mb-3">
                    <h6 class="posx-section-title">Payment Breakdown</h6>
                    <div class="posx-ink-2 text-xs font-semibold" style="font-variant-numeric: tabular-nums">
                        {{ paymentMethods }}
                    </div>
                </div>

                <!-- Sale note -->
                <div class="posx-memo mb-3">
                    <button v-if="!noteOpen" type="button" class="posx-memo-add" @click="openNote">
                        <i class="fa fa-pencil-square-o"></i>
                        <span>Add a note to this sale</span>
                        <span class="posx-memo-hint">Optional</span>
                    </button>
                    <template v-else>
                        <div class="flex items-center justify-between gap-2 mb-2">
                            <h6 class="posx-section-title mb-0">Sale Note</h6>
                            <button type="button" class="posx-memo-clear" @click="clearNote">
                                <i class="fa fa-times mr-1"></i>Remove
                            </button>
                        </div>
                        <textarea ref="noteInput" v-model="localNotes" class="posx-field" rows="2"
                            :maxlength="noteLimit"
                            placeholder="e.g. Deliver after 6 pm, gift wrap, customer will collect tomorrow…"></textarea>
                        <div class="posx-memo-foot">
                            <span>Saved with the sale</span>
                            <span>{{ localNotes.length }}/{{ noteLimit }}</span>
                        </div>
                    </template>
                </div>

                <!-- Status -->
                <div class="posx-note" :class="balanceNoteTone">
                    <div class="font-extrabold mb-0.5">
                        <i :class="`fa ${balanceIcon} mr-1.5`"></i>{{ statusText }}
                    </div>
                    <div class="opacity-90">{{ statusDescription }}</div>
                </div>
            </div>

            <div class="posx-modal-foot">
                <button type="button" class="posx-btn posx-btn-ghost" @click="close">
                    <i class="fa fa-times"></i> Cancel
                </button>
                <button type="button" class="posx-btn posx-btn-primary" @click="submit" :disabled="loading">
                    <i class="fa" :class="loading ? 'fa-spinner fa-spin' : 'fa-check-circle'"></i>
                    {{ loading ? 'Processing...' : (balanceAmount === 0 ? 'Submit' : 'Submit Anyway') }}
                </button>
            </div>
        </div>
    </div>
</template>

<script>
import { computed, nextTick, ref, watch } from 'vue'

export default {
    name: 'SaleConfirmationModal',
    props: {
        show: {
            default: false
        },
        saleData: {
            required: true
        },
        loading: {
            default: false
        },
        paymentMethod: {
            default: null
        },
        // The configured quick buttons ([{ id, name, slug, icon }]), shown before Credit.
        paymentButtons: {
            type: Array,
            default: () => []
        },
        sendToWhatsapp: {
            default: false
        },
        notes: {
            type: String,
            default: ''
        },
        tipEnabled: {
            type: Boolean,
            default: false
        },
        openCustomPayment: {
            default: () => { }
        }
    },
    emits: ['close', 'submit', 'update:paymentMethod', 'openCustomPayment', 'update:sendToWhatsapp', 'update:notes', 'update:tipPercent', 'update:tipAmount'],
    setup(props, { emit }) {
        const customerName = computed(() => {
            if (props.saleData.account_id && props.saleData.customerName) {
                // If customerName is an object with name and mobile properties
                if (typeof props.saleData.customerName === 'object' && props.saleData.customerName.name) {
                    return props.saleData.customerName
                }
                // If customerName is a string, create an object
                return {
                    name: props.saleData.customerName || 'Selected Customer',
                    mobile: props.saleData.customer_mobile || ''
                }
            }
            return {
                name: 'Walk-in Customer',
                mobile: ''
            }
        })

        const grandTotal = computed(() => {
            return parseFloat(props.saleData.grand_total) || 0
        })

        const round2 = value => Math.round((value + Number.EPSILON) * 100) / 100

        // Same choices as the mobile app's review screen.
        const tipPercents = [0, 10, 15, 20]
        const tipAmount = computed(() => parseFloat(props.saleData.tip) || 0)
        // The tip is collected with the sale but kept out of its grand total.
        const payableTotal = computed(() => round2(grandTotal.value + tipAmount.value))
        const customTipOpen = ref(false)
        const customTipInput = ref(null)
        const customTipValue = ref('')
        const isTipActive = percent => !customTipOpen.value && Math.abs(grandTotal.value * percent / 100 - tipAmount.value) < 0.006

        const openCustomTip = async () => {
            customTipOpen.value = true
            customTipValue.value = tipAmount.value || ''
            emit('update:tipAmount', customTipValue.value)
            await nextTick()
            customTipInput.value?.focus()
        }

        const pickTipPercent = (percent) => {
            customTipOpen.value = false
            emit('update:tipPercent', percent)
        }

        // Reopening the modal shows a tip that is not one of the percentages as an amount.
        watch(() => props.show, (visible) => {
            if (!visible) return
            customTipOpen.value = false
            customTipOpen.value = !tipPercents.some(isTipActive)
            customTipValue.value = tipAmount.value || ''
        })

        const paidAmount = computed(() => {
            // For credit payment (no payment), the paid amount is 0
            if (props.saleData.payment_method === 'credit' || props.paymentMethod === 'credit') {
                return 0
            }
            // For custom payment, use the total paid from custom payment data
            if (props.saleData.payment_method === 'custom' && props.saleData.custom_payment_data) {
                return parseFloat(props.saleData.custom_payment_data.totalPaid) || 0
            }
            // For cash/card payment, the paid amount equals the grand total plus any tip
            return payableTotal.value
        })

        const balanceAmount = computed(() => {
            return round2(payableTotal.value - paidAmount.value)
        })

        const balanceIcon = computed(() => {
            if (balanceAmount.value === 0) return 'fa-check-circle'
            if (balanceAmount.value > 0) return 'fa-exclamation-triangle'
            return 'fa-arrow-down'
        })

        // Tone classes instead of hardcoded hexes, so the semantic colours come
        // from the POS token layer and stay correct in dark mode.
        const balanceTone = computed(() => {
            if (balanceAmount.value === 0) return 'posx-amount-ok'
            if (balanceAmount.value > 0) return 'posx-amount-danger'
            return 'posx-amount'
        })

        const balanceNoteTone = computed(() => {
            if (balanceAmount.value === 0) return ''
            if (balanceAmount.value > 0) return 'is-danger'
            return 'is-warn'
        })

        const balanceText = computed(() => {
            if (balanceAmount.value > 0) return 'Remaining Balance'
            if (balanceAmount.value < 0) return 'Overpaid Amount'
            return 'Balance'
        })

        const statusText = computed(() => {
            if (balanceAmount.value === 0) return 'Ready to Submit'
            if (balanceAmount.value > 0) return 'Partial Payment'
            return 'Overpaid Transaction'
        })

        const statusDescription = computed(() => {
            if (balanceAmount.value === 0) return 'Transaction is fully paid and ready to submit'
            if (balanceAmount.value > 0) return 'Transaction has a remaining balance'
            return 'Transaction amount exceeds payment'
        })

        const formatNumber = (value, decimals = 2) => {
            const num = parseFloat(value) || 0
            return num.toLocaleString('en-US', {
                minimumFractionDigits: decimals,
                maximumFractionDigits: decimals
            })
        }

        const paymentMethods = computed(() => {
            if (props.saleData.payment_method === 'custom' && props.saleData.custom_payment_data?.payments) {
                return props.saleData.custom_payment_data.payments
                    .map(p => `${p.name}: ${formatNumber(parseFloat(p.amount))}`)
                    .join(', ')
            }
            const isMethod = id => id !== null && (props.saleData.payment_method === id || props.paymentMethod === id)
            const button = props.paymentButtons.find(b => isMethod(b.id))
            if (button) return `${button.name} Payment`
            if (props.saleData.payment_method === 'credit' || props.paymentMethod === 'credit') return 'Credit Payment (No Payment)'
            return null
        })

        const buttonIcon = (button) => {
            if (button.icon) return `fa-${button.icon}`
            const name = `${button.slug || ''} ${button.name || ''}`.toLowerCase()
            if (name.includes('cash')) return 'fa-money'
            if (name.includes('bank') || name.includes('transfer')) return 'fa-university'
            return 'fa-credit-card'
        }

        const localPaymentMethod = computed({
            get() {
                return props.paymentMethod
            },
            set(value) {
                emit('update:paymentMethod', value)
            }
        })

        const localSendToWhatsapp = computed({
            get() {
                return props.sendToWhatsapp
            },
            set(value) {
                emit('update:sendToWhatsapp', value)
            }
        })

        const noteLimit = 1000
        const noteInput = ref(null)
        // Starts open when the ticket already carries a note (an edited sale or
        // draft), otherwise folded down to a one-line prompt.
        const noteOpen = ref(!!props.notes)
        watch(() => props.show, (visible) => {
            if (visible) noteOpen.value = !!props.notes
        })

        const localNotes = computed({
            get() {
                return props.notes || ''
            },
            set(value) {
                emit('update:notes', value)
            }
        })

        const openNote = async () => {
            noteOpen.value = true
            await nextTick()
            noteInput.value?.focus()
        }

        const clearNote = () => {
            emit('update:notes', '')
            noteOpen.value = false
        }

        const localCustomPaymentCount = computed(() => {
            if (props.saleData.custom_payment_data?.payments) {
                return props.saleData.custom_payment_data.payments.length
            }
            return 0
        })

        const close = () => {
            emit('close')
        }

        const submit = () => {
            emit('submit')
        }

        return {
            customerName,
            grandTotal,
            tipPercents,
            tipAmount,
            payableTotal,
            isTipActive,
            customTipOpen,
            customTipInput,
            customTipValue,
            openCustomTip,
            pickTipPercent,
            paidAmount,
            balanceAmount,
            balanceIcon,
            balanceTone,
            balanceNoteTone,
            balanceText,
            statusText,
            statusDescription,
            paymentMethods,
            buttonIcon,
            localPaymentMethod,
            localSendToWhatsapp,
            localCustomPaymentCount,
            noteLimit,
            noteInput,
            noteOpen,
            localNotes,
            openNote,
            clearNote,
            formatNumber,
            close,
            submit
        }
    }
}
</script>
