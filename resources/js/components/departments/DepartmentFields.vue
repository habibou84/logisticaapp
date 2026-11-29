<template>
  <!-- Client à départements (back-office) : point de départ (le siège ou un département), puis destination extérieure ou interne -->
  <section class="card p-5 space-y-4">
    <h3 class="flex items-center gap-2.5 text-lg font-semibold"><span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-slate-100"><Icone nom="entreprise" /></span>Point de départ</h3>
    <div class="grid sm:grid-cols-2 gap-3">
      <div>
        <label class="label" for="dep-from">D'où part la course ?<span v-if="settings.required"> *</span></label>
        <select id="dep-from" v-model="senderValue" class="input" :required="settings.required">
          <option :value="null" disabled>Choisir…</option>
          <option v-if="!scope" value="hq">Le siège</option>
          <option v-for="d in senders" :key="d.id" :value="d.id">{{ d.label }}{{ quotaText(d) }}</option>
        </select>
        <p v-if="errors.department_id" class="field-error">{{ errors.department_id[0] }}</p>
      </div>
      <div v-if="settings.requested_by !== 'off'">
        <label class="label" for="dep-by">Demandé par<span v-if="settings.requested_by === 'required'"> *</span></label>
        <input id="dep-by" v-model="form.requested_by" class="input" maxlength="120" :required="settings.requested_by === 'required'" placeholder="Nom de la personne du département">
        <p v-if="errors.requested_by" class="field-error">{{ errors.requested_by[0] }}</p>
      </div>
    </div>
    <PointCard v-if="startInfo" :info="startInfo" />
  </section>

  <section class="card p-5 space-y-4">
    <h3 class="flex items-center gap-2.5 text-lg font-semibold"><span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-slate-100"><Icone nom="adresse" /></span>Destination</h3>
    <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="Destination">
      <button type="button" role="radio" :aria-checked="!internal" :class="chip(!internal)" @click="setInternal(false)">Adresse extérieure</button>
      <button type="button" role="radio" :aria-checked="internal" :class="chip(internal)" @click="setInternal(true)">Adresse interne</button>
    </div>
    <template v-if="internal">
      <div>
        <label class="label" for="dep-to">Livrer à *</label>
        <select id="dep-to" v-model="targetValue" class="input" required>
          <option :value="null" disabled>Choisir…</option>
          <option v-if="!form.from_headquarters" value="hq">Le siège</option>
          <option v-for="d in all.filter((x) => x.id !== form.department_id)" :key="d.id" :value="d.id">{{ d.label }}</option>
        </select>
        <p v-if="errors.to_department_id" class="field-error">{{ errors.to_department_id[0] }}</p>
      </div>
      <template v-if="targetInfo">
        <PointCard :info="targetInfo" :contact="false" />
        <div class="grid sm:grid-cols-2 gap-3">
          <div>
            <label class="label" for="dep-contact">Personne contact</label>
            <input id="dep-contact" v-model="form.recipient_name" class="input" maxlength="255" placeholder="Nom de la personne qui reçoit">
          </div>
          <div>
            <label class="label" for="dep-phone">Son téléphone</label>
            <input id="dep-phone" v-model="form.recipient_phone" class="input" inputmode="tel" placeholder="07 00 00 00 00">
            <p v-if="errors.recipient_phone" class="field-error">{{ errors.recipient_phone[0] }}</p>
          </div>
        </div>
      </template>
    </template>
  </section>
</template>

<script setup>
import Icone from '../ui/Icone.vue'
import { computed, h, watch } from 'vue'
import { pointInfo } from '../../utils/departments'

const props = defineProps({
  form: { type: Object, required: true },
  all: { type: Array, required: true },
  senders: { type: Array, required: true },
  settings: { type: Object, required: true },
  // Départements de l'employé (null : il peut partir du siège ou de n'importe quel département)
  scope: { type: Array, default: null },
  headquarters: { type: Object, default: null },
  errors: { type: Object, default: () => ({}) },
})
// Destination interne (siège ou département) plutôt qu'extérieure
const internal = defineModel('internal', { type: Boolean, default: false })

const chip = (on) => ['rounded-full px-3 py-1 text-sm ring-1', on ? 'bg-slate-900 text-white ring-slate-900' : 'bg-white ring-slate-300']
const quotaText = (d) => (d.usage?.quota ? ` · ${d.usage.used}/${d.usage.quota} ce mois` : '')

// Adresse et contact d'un point (siège ou département)
const PointCard = (p) => h('div', { class: 'rounded-xl bg-slate-50 px-3 py-2 text-sm text-slate-700' }, [
  h('p', [h(Icone, { nom: 'adresse', taille: 'petite', class: 'inline align-text-bottom' }), ` ${p.info.address || 'Adresse non renseignée'}`, p.info.landmark ? h('span', { class: 'text-slate-600' }, ` · ${p.info.landmark}`) : null]),
  p.contact !== false && (p.info.contact || p.info.phone)
    ? h('p', { class: 'mt-0.5' }, [h(Icone, { nom: 'client', taille: 'petite', class: 'inline align-text-bottom' }), ` ${p.info.contact}`, p.info.phone ? h('span', { class: 'text-slate-600' }, ` · ${p.info.phone}`) : null])
    : null,
])
PointCard.props = ['info', 'contact']

// Point de départ : le siège ('hq') ou un département
const senderValue = computed({
  get: () => (props.form.from_headquarters ? 'hq' : props.form.department_id),
  set: (v) => Object.assign(props.form, { from_headquarters: v === 'hq' ? true : null, department_id: v === 'hq' ? null : v }),
})
// Livrer à : le siège ou un autre département
const targetValue = computed({
  get: () => (props.form.to_headquarters ? 'hq' : props.form.to_department_id),
  set: (v) => Object.assign(props.form, { to_headquarters: v === 'hq' ? true : null, to_department_id: v === 'hq' ? null : v }),
})
const startInfo = computed(() => pointInfo(senderValue.value, props.all, props.headquarters))
const targetInfo = computed(() => pointInfo(targetValue.value, props.all, props.headquarters))

function setInternal(on) {
  internal.value = on
  if (!on) Object.assign(props.form, { to_department_id: null, to_headquarters: null })
}
// Employé rattaché à un seul département : il part de celui-ci ; département qui n'est plus possible : retiré
watch(() => props.senders, (list) => {
  if (props.scope && list.length === 1 && !props.form.department_id) props.form.department_id = list[0].id
  if (props.form.department_id && !list.some((d) => d.id === props.form.department_id)) props.form.department_id = null
}, { immediate: true })
// La destination ne peut pas être le point de départ
watch(senderValue, (v) => {
  if (v !== null && v === targetValue.value) targetValue.value = null
})
// Destination interne choisie : contact et téléphone proposés (modifiables) ; retour à l'extérieur : on vide
watch(targetValue, (v) => {
  const info = pointInfo(v, props.all, props.headquarters)
  props.form.recipient_name = info?.contact || ''
  props.form.recipient_phone = info?.phone || ''
})
</script>
