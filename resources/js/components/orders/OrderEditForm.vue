<template>
  <!-- Modification complète d'une course : livraison, ramassage, colis, montants. Seuls les champs changés sont envoyés. -->
  <form class="space-y-6" novalidate @submit.prevent="submit" @keydown.ctrl.enter.prevent="submit">
    <p v-if="!order.edit?.allowed" class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900 ring-1 ring-amber-200">
      <Icone nom="verrou" taille="petite" class="inline align-[-0.15em]" /> {{ order.edit?.reason || 'Cette course ne peut plus être modifiée.' }}
    </p>

    <template v-else>
      <!-- Livraison -->
      <section class="space-y-3">
        <h3 class="font-semibold">Destinataire et livraison</h3>
        <div class="grid gap-3 sm:grid-cols-2">
          <div>
            <label :class="ui.label" :for="`${uid}-phone`">Téléphone *</label>
            <input :id="`${uid}-phone`" v-model="form.recipient_phone" :class="cls('recipient_phone')" inputmode="tel" autocomplete="off">
            <p v-if="errors.recipient_phone" class="field-error">{{ errors.recipient_phone[0] }}</p>
          </div>
          <div>
            <label :class="ui.label" :for="`${uid}-phone2`">Second téléphone</label>
            <input :id="`${uid}-phone2`" v-model="form.recipient_phone2" :class="cls('recipient_phone2')" inputmode="tel" autocomplete="off">
            <p v-if="errors.recipient_phone2" class="field-error">{{ errors.recipient_phone2[0] }}</p>
          </div>
          <div class="sm:col-span-2">
            <label :class="ui.label" :for="`${uid}-name`">Nom</label>
            <input :id="`${uid}-name`" v-model="form.recipient_name" :class="cls('recipient_name')" maxlength="255">
          </div>
          <div class="sm:col-span-2">
            <CommuneQuartier
              :id="`${uid}-zone`" v-model="form.delivery_zone_id" :zones="zones" required :mobile="mobile" :stacked="mobile"
              commune-label="Commune ou ville de livraison" :input-class="cls('delivery_zone_id')" @added="(z) => zones.push(z)"
            />
            <p v-if="form.delivery_zone_id === null" class="mt-1 text-xs text-amber-800">Quartier pas encore choisi : la course garde son lieu actuel ({{ order.delivery.zone_name }}).</p>
            <p v-if="errors.delivery_zone_id" class="field-error">{{ errors.delivery_zone_id[0] }}</p>
          </div>
          <div>
            <label :class="ui.label" :for="`${uid}-address`">Adresse</label>
            <input :id="`${uid}-address`" v-model="form.delivery_address" :class="cls('delivery_address')" maxlength="500">
          </div>
          <div>
            <label :class="ui.label" :for="`${uid}-landmark`">Repère</label>
            <input :id="`${uid}-landmark`" v-model="form.delivery_landmark" :class="cls('delivery_landmark')" maxlength="255">
          </div>
          <div>
            <label :class="ui.label" :for="`${uid}-date`">Jour de livraison</label>
            <input :id="`${uid}-date`" v-model="form.delivery_scheduled_date" type="date" :class="cls('delivery_scheduled_date')">
            <p v-if="errors.delivery_scheduled_date" class="field-error">{{ errors.delivery_scheduled_date[0] }}</p>
          </div>
          <div>
            <label :class="ui.label" :for="`${uid}-slot`">Créneau</label>
            <select :id="`${uid}-slot`" v-model="form.delivery_time_slot" :class="cls('delivery_time_slot')">
              <option :value="null">Indifférent</option>
              <option v-for="s in slots" :key="s.value" :value="s.value">{{ s.label }}</option>
            </select>
          </div>
          <PositionField
            class="sm:col-span-2" label="Position GPS de la livraison" :lat="form.delivery_lat" :lng="form.delivery_lng" :button-class="ui.secondary"
            @change="(p) => { form.delivery_lat = p?.lat ?? null; form.delivery_lng = p?.lng ?? null }"
          />
        </div>
      </section>

      <!-- Ramassage (ou collecte) -->
      <section class="space-y-3">
        <h3 class="font-semibold capitalize">{{ pickupWord(order.activity) }}</h3>
        <p v-if="lockNote(PICKUP)" :class="LOCK_NOTE"><Icone nom="verrou" taille="petite" class="inline align-[-0.15em]" /> {{ lockNote(PICKUP) }}</p>
        <div v-if="!order.from_warehouse" class="grid gap-3 sm:grid-cols-2">
          <div class="sm:col-span-2">
            <CommuneQuartier
              :id="`${uid}-pzone`" v-model="form.pickup_zone_id" :zones="zones" required :mobile="mobile" :stacked="mobile" :disabled="locked('pickup_zone_id')"
              :commune-label="`Commune ou ville de ${pickupWord(order.activity)}`" :input-class="cls('pickup_zone_id')" @added="(z) => zones.push(z)"
            />
            <p v-if="form.pickup_zone_id === null && !locked('pickup_zone_id')" class="mt-1 text-xs text-amber-800">Quartier pas encore choisi : la course garde son lieu actuel ({{ order.pickup.zone_name }}).</p>
            <p v-if="errors.pickup_zone_id" class="field-error">{{ errors.pickup_zone_id[0] }}</p>
          </div>
          <div>
            <label :class="ui.label" :for="`${uid}-paddress`">Adresse</label>
            <input :id="`${uid}-paddress`" v-model="form.pickup_address" :class="cls('pickup_address')" :disabled="locked('pickup_address')" maxlength="500">
          </div>
          <div>
            <label :class="ui.label" :for="`${uid}-plandmark`">Repère</label>
            <input :id="`${uid}-plandmark`" v-model="form.pickup_landmark" :class="cls('pickup_landmark')" :disabled="locked('pickup_landmark')" maxlength="255">
          </div>
          <div>
            <label :class="ui.label" :for="`${uid}-pcontact`">Personne à voir</label>
            <input :id="`${uid}-pcontact`" v-model="form.pickup_contact_name" :class="cls('pickup_contact_name')" :disabled="locked('pickup_contact_name')" maxlength="255">
          </div>
          <div>
            <label :class="ui.label" :for="`${uid}-pphone`">Téléphone</label>
            <input :id="`${uid}-pphone`" v-model="form.pickup_phone" :class="cls('pickup_phone')" :disabled="locked('pickup_phone')" inputmode="tel" autocomplete="off">
            <p v-if="errors.pickup_phone" class="field-error">{{ errors.pickup_phone[0] }}</p>
          </div>
          <PositionField
            v-if="!locked('pickup_lat')" class="sm:col-span-2" :label="`Position GPS du lieu de ${pickupWord(order.activity)}`" :lat="form.pickup_lat" :lng="form.pickup_lng" :button-class="ui.secondary"
            @change="(p) => { form.pickup_lat = p?.lat ?? null; form.pickup_lng = p?.lng ?? null }"
          />
        </div>
      </section>

      <!-- Colis ou envoi -->
      <section class="space-y-3">
        <h3 class="font-semibold">{{ order.billed_monthly ? 'Envoi' : 'Colis' }}</h3>
        <p v-if="lockNote(PARCEL)" :class="LOCK_NOTE"><Icone nom="verrou" taille="petite" class="inline align-[-0.15em]" /> {{ lockNote(PARCEL) }}</p>
        <div class="grid gap-3 sm:grid-cols-2">
          <!-- Distribution, MAD : type d'envoi, nombre, délai -->
          <template v-if="order.billed_monthly">
            <p v-if="multiContents" :class="[LOCK_NOTE, 'sm:col-span-2']">
              <Icone nom="verrou" taille="petite" class="inline align-[-0.15em]" /> Plusieurs types d'envoi dans cette course ({{ order.package.shipment_contents.map((c) => `${c.quantity} ${c.label}`).join(', ') }}) : le type et le nombre ne se modifient pas ici.
            </p>
            <div v-if="!multiContents" class="sm:col-span-2">
              <p :class="ui.label">Type d'envoi</p>
              <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="Type d'envoi">
                <button
                  v-for="t in SHIPMENT_TYPES" :key="t.value" type="button" role="radio" :aria-checked="form.shipment_type === t.value"
                  :class="['rounded-full px-3 py-1 text-sm ring-1', form.shipment_type === t.value ? 'bg-slate-900 text-white ring-slate-900' : 'bg-white ring-slate-300']"
                  @click="form.shipment_type = t.value"
                >
                  {{ t.label }} <span class="opacity-70">{{ t.hint }}</span>
                </button>
              </div>
              <p v-if="errors.shipment_type" class="field-error">{{ errors.shipment_type[0] }}</p>
            </div>
            <div v-if="!multiContents && ['pli', 'cheque'].includes(form.shipment_type)">
              <label :class="ui.label" :for="`${uid}-qty`">Nombre de {{ form.shipment_type === 'cheque' ? 'chèques' : 'plis' }}</label>
              <input :id="`${uid}-qty`" v-model.number="form.shipment_quantity" type="number" min="1" max="10000" :class="cls('shipment_quantity')">
              <p v-if="errors.shipment_quantity" class="field-error">{{ errors.shipment_quantity[0] }}</p>
            </div>
            <div v-if="form.shipment_type === 'pli'">
              <label :class="ui.label" :for="`${uid}-pli`">Ce pli est</label>
              <input :id="`${uid}-pli`" v-model="form.pli_kind" :list="`${uid}-plis`" maxlength="60" :class="cls('pli_kind')" placeholder="Facture, courrier…">
              <datalist :id="`${uid}-plis`"><option v-for="k in pliKinds" :key="k" :value="k" /></datalist>
            </div>
            <div>
              <label :class="ui.label" :for="`${uid}-delay`">Délai de livraison</label>
              <select :id="`${uid}-delay`" v-model="form.delivery_delay" :class="cls('delivery_delay')">
                <option v-if="form.delivery_delay === null" :value="null">Délai du contrat</option>
                <option value="24h">24 h</option>
                <option value="48h">48 h</option>
                <option value="72h">72 h</option>
              </select>
              <p v-if="errors.delivery_delay" class="field-error">{{ errors.delivery_delay[0] }}</p>
            </div>
            <div>
              <label :class="ui.label" :for="`${uid}-declared`">Valeur déclarée (F CFA)</label>
              <input :id="`${uid}-declared`" v-model.number="form.declared_value" type="number" min="0" step="1000" inputmode="numeric" :class="cls('declared_value')">
              <p v-if="errors.declared_value" class="field-error">{{ errors.declared_value[0] }}</p>
            </div>
          </template>
          <div class="sm:col-span-2">
            <label :class="ui.label" :for="`${uid}-desc`">Contenu</label>
            <input :id="`${uid}-desc`" v-model="form.description" :class="cls('description')" maxlength="1000" placeholder="Ex. : 2 robes, 1 sac">
          </div>
          <div>
            <label :class="ui.label" :for="`${uid}-weight`">Poids (kg)</label>
            <input :id="`${uid}-weight`" v-model.number="form.weight_kg" type="number" min="0" max="500" step="0.1" :class="cls('weight_kg')" :disabled="locked('weight_kg')">
            <p v-if="errors.weight_kg" class="field-error">{{ errors.weight_kg[0] }}</p>
          </div>
          <div v-if="!order.billed_monthly">
            <label :class="ui.label" :for="`${uid}-size`">Taille</label>
            <select :id="`${uid}-size`" v-model="form.package_size" :class="cls('package_size')" :disabled="locked('package_size')">
              <option :value="null">Non précisée</option>
              <option v-for="s in ['S', 'M', 'L', 'XL']" :key="s" :value="s">{{ s }}</option>
            </select>
          </div>
          <div>
            <label :class="ui.label" :for="`${uid}-ref`">Référence commande</label>
            <input :id="`${uid}-ref`" v-model="form.merchant_reference" :class="cls('merchant_reference')" maxlength="100">
          </div>
          <div class="sm:col-span-2 flex flex-wrap gap-x-6 gap-y-2">
            <label class="flex items-center gap-2 text-sm"><input v-model="form.is_express" type="checkbox"> <span class="inline-flex items-center gap-1"><Icone nom="rapide" taille="petite" />Express</span></label>
            <label :class="['flex items-center gap-2 text-sm', locked('is_fragile') ? 'opacity-50' : '']"><input v-model="form.is_fragile" type="checkbox" :disabled="locked('is_fragile')"> <span class="inline-flex items-center gap-1"><Icone nom="fragile" taille="petite" />Fragile</span></label>
          </div>
          <!-- Distribution, MAD : décharge remise au livreur au ramassage, donc avant celui-ci -->
          <template v-if="order.billed_monthly && !locked('weight_kg')">
            <label class="sm:col-span-2 flex items-start gap-2 text-sm">
              <input v-model="form.requires_discharge" type="checkbox" class="mt-1">
              <span><b class="inline-flex items-center gap-1"><Icone nom="decharge" taille="petite" />Décharge</b> à faire signer par le destinataire, puis rapportée au client</span>
            </label>
            <div v-if="form.requires_discharge" class="sm:col-span-2">
              <label :class="ui.label" :for="`${uid}-discharge`">Précision sur la décharge</label>
              <input :id="`${uid}-discharge`" v-model="form.discharge_note" :class="cls('discharge_note')" maxlength="255" placeholder="Ex. : décharge en 2 exemplaires">
              <p v-if="errors.discharge_note" class="field-error">{{ errors.discharge_note[0] }}</p>
            </div>
          </template>
          <div class="sm:col-span-2">
            <label :class="ui.label" :for="`${uid}-note`">Instruction pour le livreur</label>
            <input :id="`${uid}-note`" v-model="form.merchant_note" :class="cls('merchant_note')" maxlength="1000" placeholder="Ex. : appeler avant de passer">
          </div>
        </div>
      </section>

      <!-- Montants (e-commerce) ; distribution, MAD : facture du mois, rien à encaisser -->
      <section v-if="!order.billed_monthly" class="space-y-3">
        <h3 class="font-semibold">Montants</h3>
        <p v-if="lockNote(MONEY)" :class="LOCK_NOTE"><Icone nom="verrou" taille="petite" class="inline align-[-0.15em]" /> {{ lockNote(MONEY) }}</p>
        <div class="grid gap-3 sm:grid-cols-2">
          <div>
            <label :class="ui.label" :for="`${uid}-items`">Montant des articles à encaisser (F)</label>
            <input :id="`${uid}-items`" v-model.number="form.items_amount" type="number" min="0" step="50" inputmode="numeric" :class="cls('items_amount')" :disabled="locked('items_amount')">
            <p v-if="errors.items_amount" class="field-error">{{ errors.items_amount[0] }}</p>
          </div>
          <div>
            <label :class="ui.label" :for="`${uid}-payer`">Frais de livraison payés par</label>
            <select :id="`${uid}-payer`" v-model="form.fee_payer" :class="cls('fee_payer')" :disabled="locked('fee_payer')">
              <option value="merchant">{{ isMerchant ? 'Moi (déduits du reversement)' : 'Le client (déduits du reversement)' }}</option>
              <option value="recipient">Le destinataire (ajoutés à l'encaissement)</option>
            </select>
            <p v-if="errors.fee_payer" class="field-error">{{ errors.fee_payer[0] }}</p>
          </div>
        </div>
      </section>

      <!-- Pied : effet sur le prix, puis enregistrer -->
      <div class="sticky bottom-0 -mx-4 border-t bg-white px-4 py-3 space-y-2">
        <p v-if="error" class="rounded bg-red-50 px-3 py-2 text-sm text-red-700 ring-1 ring-red-200" role="alert">{{ error }}</p>
        <div class="text-sm" aria-live="polite">
          <p v-if="previewError" class="text-red-600">{{ previewError }}</p>
          <template v-else-if="order.billed_monthly">
            <p v-if="preview?.after.billing_label">Facture du mois : <strong>{{ preview.after.billing_label }}</strong><template v-if="preview.after.billing_amount"> · {{ money(preview.after.billing_amount) }}</template></p>
            <p v-else class="text-slate-600">Facturée au mois : rien à encaisser auprès du destinataire.</p>
          </template>
          <template v-else>
            <p>Frais de livraison : <Change :from="order.amounts.total_fees" :to="preview?.after.total_fees" /></p>
            <p>À encaisser auprès du destinataire : <Change :from="order.amounts.cod_amount" :to="preview?.after.cod_amount" /></p>
          </template>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-2">
          <p class="text-xs text-slate-600">{{ count ? `${count} champ${count > 1 ? 's' : ''} modifié${count > 1 ? 's' : ''}` : 'Aucun changement' }}</p>
          <div class="flex gap-2">
            <button type="button" :class="ui.secondary" :disabled="saving" @click="$emit('cancel')">Annuler</button>
            <button type="submit" :class="ui.primary" :disabled="saving || !count" title="Ctrl + Entrée">{{ saving ? 'Enregistrement…' : 'Enregistrer' }}</button>
          </div>
        </div>
      </div>
    </template>
  </form>
</template>

<script setup>
import { computed, h, onBeforeUnmount, reactive, ref, watch } from 'vue'
import http, { apiErrorMessage } from '../../bootstrap/axios'
import { useAuthStore } from '../../stores/auth'
import { money, pickupWord } from '../../utils/format'
import { lockedReason, orderEditChanges, orderEditValues, PRICE_FIELDS, TIME_SLOTS, useEditZones } from '../../utils/orderEdit'
import CommuneQuartier from '../CommuneQuartier.vue'
import Icone from '../ui/Icone.vue'
import PositionField from './PositionField.vue'

const props = defineProps({
  order: { type: Object, required: true },
  // Espace client sur téléphone : styles mobiles
  mobile: { type: Boolean, default: false },
})
// refreshed : la course a été modifiée par quelqu'un d'autre, voici sa version à jour (la saisie en cours est gardée)
const emit = defineEmits(['saved', 'cancel', 'dirty', 'refreshed'])

const auth = useAuthStore()
const isMerchant = computed(() => !!auth.user?.merchant_id)
const uid = `edit-${props.order.id}`
const slots = TIME_SLOTS
const SHIPMENT_TYPES = [
  { value: 'pli', label: 'Pli', hint: '0-500 g' },
  { value: 'colis', label: 'Colis', hint: '0-5 kg' },
  { value: 'cheque', label: 'Chèque', hint: 'à l\'unité' },
]
const LOCK_NOTE = 'rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900 ring-1 ring-amber-200'
const PICKUP = ['pickup_zone_id', 'pickup_address', 'pickup_landmark', 'pickup_contact_name', 'pickup_phone']
const PARCEL = ['weight_kg', 'package_size', 'is_fragile']
const MONEY = ['items_amount', 'fee_payer']
// Chèques, plis et colis remis dans la même course : chaque type a sa ligne de facturation
const multiContents = computed(() => (props.order.package.shipment_contents?.length ?? 0) > 1)
const pliKinds = computed(() => (auth.user?.company?.shipment_settings?.pli_kinds || []).filter((k) => k.toLowerCase() !== 'autre'))

const ui = computed(() => (props.mobile
  ? { input: 'm-input', label: 'm-label', primary: 'm-btn-primary', secondary: 'rounded-xl bg-slate-100 px-4 py-3 text-sm font-medium' }
  : { input: 'input', label: 'label', primary: 'btn-primary', secondary: 'btn-secondary' }))

const form = reactive(orderEditValues(props.order))
const errors = ref({})
const error = ref('')
const saving = ref(false)

const locked = (field) => lockedReason(props.order, field) !== null
const lockNote = (fields) => fields.map((f) => lockedReason(props.order, f)).find(Boolean) ?? null
const cls = (field) => [ui.value.input, 'disabled:bg-slate-100 disabled:text-slate-500', errors.value[field] ? 'border-red-500 ring-1 ring-red-500' : '']

// Champs changés (les verrouillés ne sont jamais envoyés)
const changes = computed(() => Object.fromEntries(Object.entries(orderEditChanges(props.order, form))
  .filter(([f]) => !locked(f) && !(multiContents.value && ['shipment_type', 'shipment_quantity'].includes(f)))))
const count = computed(() => Object.keys(changes.value).length)
watch(count, (n) => emit('dirty', n > 0), { immediate: true })

// Ancien montant barré quand la modification le change
const Change = (p) => (p.to === undefined || p.to === null || p.to === p.from
  ? h('strong', money(p.from))
  : [h('s', { class: 'text-slate-500' }, money(p.from)), ' ', h('strong', { class: 'text-emerald-700' }, money(p.to))])
Change.props = ['from', 'to']

const zones = useEditZones()

// Aperçu : ce que deviennent le prix et le montant à encaisser, calculés par le serveur
const preview = ref(null)
const previewError = ref('')
const priceChanges = computed(() => JSON.stringify(Object.fromEntries(Object.entries(changes.value).filter(([f]) => PRICE_FIELDS.includes(f)))))
let timer
let seq = 0
watch(priceChanges, (json) => {
  clearTimeout(timer)
  const payload = JSON.parse(json)
  previewError.value = ''
  if (!Object.keys(payload).length) return (preview.value = null)
  timer = setTimeout(async () => {
    const mine = ++seq
    try {
      const { data } = await http.post(`/orders/${props.order.id}/edit-preview`, payload)
      if (mine === seq) preview.value = data.data
    } catch (e) {
      if (mine !== seq) return
      preview.value = null
      previewError.value = apiErrorMessage(e)
    }
  }, 350)
})
onBeforeUnmount(() => clearTimeout(timer))

async function submit() {
  if (saving.value || !count.value) return
  errors.value = {}
  error.value = ''
  saving.value = true
  try {
    // « expected » : ce que l'écran affichait, pour refuser si quelqu'un a changé ces champs entre-temps
    const { data } = await http.patch(`/orders/${props.order.id}`, { ...changes.value, expected: orderEditValues(props.order, Object.keys(changes.value)) })
    emit('saved', data.data, Object.keys(changes.value))
  } catch (e) {
    errors.value = e.response?.data?.errors || {}
    error.value = apiErrorMessage(e)
    if (errors.value.stale) {
      const fresh = await http.get(`/orders/${props.order.id}`).catch(() => null)
      if (fresh) emit('refreshed', fresh.data.data)
    }
  } finally {
    saving.value = false
  }
}
</script>
