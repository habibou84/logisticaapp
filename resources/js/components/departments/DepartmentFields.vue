<template>
  <!-- Client à départements (back-office) : qui demande, pour qui (le siège, un département, une autre personne) ;
       le département qui envoie n'est demandé, en dernier, que s'il ne se déduit pas du compte -->
  <section v-if="visible" class="card p-4 space-y-4">
    <h3 class="font-semibold">La demande</h3>
    <div v-if="settings.requested_by !== 'off'">
      <label class="label" for="dep-by">Demandé par<span v-if="settings.requested_by === 'required'"> *</span></label>
      <input id="dep-by" v-model="form.requested_by" class="input" maxlength="120" :required="settings.requested_by === 'required'" placeholder="Nom de la personne">
      <p v-if="errors.requested_by" class="field-error">{{ errors.requested_by[0] }}</p>
    </div>
    <div v-if="settings.internal_mail">
      <p class="label">Pour qui ?</p>
      <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="Pour qui">
        <button v-for="k in kinds" :key="k.value" type="button" role="radio" :aria-checked="kind === k.value" :class="chip(kind === k.value)" @click="kind = k.value">{{ k.label }}</button>
      </div>
      <p v-if="kind === 'hq'" class="mt-1 text-xs text-slate-600">Remis au siège, à l'adresse et au contact du client.</p>
      <div v-if="kind === 'department'" class="mt-2">
        <label class="label" for="dep-to">Département destinataire *</label>
        <select id="dep-to" v-model="form.to_department_id" class="input" required>
          <option :value="null" disabled>Choisir…</option>
          <option v-for="d in targets" :key="d.id" :value="d.id">{{ d.label }}</option>
        </select>
        <p v-if="target" class="mt-1 text-xs text-slate-600">
          Remis à {{ target.manager_name || 'son responsable' }}<template v-if="target.location"> · {{ target.location }}</template><template v-if="target.own_address"> · {{ target.pickup_zone_name }}</template>
        </p>
      </div>
      <p v-if="errors.to_department_id" class="field-error">{{ errors.to_department_id[0] }}</p>
    </div>
    <div v-if="askSender">
      <label class="label" for="dep-from">Département qui envoie<span v-if="senderRequired"> *</span></label>
      <select id="dep-from" v-model="form.department_id" class="input" :required="senderRequired">
        <option v-if="!senderRequired" :value="null">Aucun (le siège)</option>
        <option v-else :value="null" disabled>Choisir…</option>
        <option v-for="d in senders.filter((x) => x.id !== form.to_department_id)" :key="d.id" :value="d.id">{{ d.label }}{{ quotaText(d) }}</option>
      </select>
      <p v-if="sender?.location" class="mt-1 text-xs text-slate-600"><Icone nom="entreprise" taille="petite" class="inline align-text-bottom" /> {{ sender.location }}<template v-if="sender.own_address"> · collecte à son adresse ({{ sender.pickup_zone_name }})</template></p>
    </div>
    <p v-if="errors.department_id" class="field-error">{{ errors.department_id[0] }}</p>
  </section>
</template>

<script setup>
import Icone from '../ui/Icone.vue'
import { computed, watch } from 'vue'

const props = defineProps({
  form: { type: Object, required: true },
  all: { type: Array, required: true },
  senders: { type: Array, required: true },
  settings: { type: Object, required: true },
  scope: { type: Array, default: null },
  errors: { type: Object, default: () => ({}) },
})
// Pour qui : 'hq' (le siège), 'department' ou 'person' (destinataire et annuaire)
const kind = defineModel('kind', { type: String, default: 'person' })

const sender = computed(() => props.all.find((d) => d.id === props.form.department_id))
const target = computed(() => props.all.find((d) => d.id === props.form.to_department_id))
const targets = computed(() => props.all.filter((d) => d.id !== props.form.department_id))
const chip = (on) => ['rounded-full px-3 py-1 text-sm ring-1', on ? 'bg-slate-900 text-white ring-slate-900' : 'bg-white ring-slate-300']
const quotaText = (d) => (d.usage?.quota ? ` · ${d.usage.used}/${d.usage.quota} ce mois` : '')
const kinds = computed(() => [
  { value: 'hq', label: 'Le siège' },
  ...(props.all.length > 1 || !props.form.department_id ? [{ value: 'department', label: 'Un département' }] : []),
  { value: 'person', label: 'Une autre personne' },
])

watch(kind, (k) => Object.assign(props.form, { to_headquarters: k === 'hq' ? true : null, to_department_id: k === 'department' ? props.form.to_department_id : null }))

// Département qui envoie : choisi d'office s'il est le seul possible et qu'il en faut un (obligatoire, compte
// rattaché, envoi au siège) ; demandé en dernier seulement quand il en faut un et qu'il ne se déduit pas
const senderRequired = computed(() => !!props.settings.required || !!props.scope || !!props.form.to_headquarters)
const autoSender = computed(() => props.senders.length === 1 && senderRequired.value)
const askSender = computed(() => props.senders.length > 1 && (senderRequired.value || !!props.form.department_id))
const visible = computed(() => props.settings.requested_by !== 'off' || props.settings.internal_mail || askSender.value || !!props.errors.department_id)
watch([() => props.senders, autoSender], ([list]) => {
  if (autoSender.value && !props.form.department_id) props.form.department_id = list[0].id
  if (props.form.department_id && !list.some((d) => d.id === props.form.department_id)) props.form.department_id = null
}, { immediate: true })
</script>
