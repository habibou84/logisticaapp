<template>
  <!-- Client à départements (back-office) : qui demande, pour qui (le siège, un département, une autre personne),
       et d'où part la course (le siège ou un département) -->
  <section class="card p-4 space-y-4">
    <h3 class="font-semibold">La demande</h3>
    <div v-if="settings.requested_by !== 'off'">
      <label class="label" for="dep-by">Demandé par<span v-if="settings.requested_by === 'required'"> *</span></label>
      <input id="dep-by" v-model="form.requested_by" class="input" maxlength="120" :required="settings.requested_by === 'required'" placeholder="Nom de la personne">
      <p v-if="errors.requested_by" class="field-error">{{ errors.requested_by[0] }}</p>
    </div>
    <div>
      <p class="label">Pour qui ?</p>
      <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="Pour qui">
        <button v-for="k in KINDS" :key="k.value" type="button" role="radio" :aria-checked="kind === k.value" :class="chip(kind === k.value)" @click="kind = k.value">{{ k.label }}</button>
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
    <div>
      <label class="label" for="dep-from">Départ : d'où part la course ?<span v-if="startRequired"> *</span></label>
      <select id="dep-from" v-model="form.department_id" class="input" :required="startRequired">
        <option v-if="!senderRequired" :value="null" :disabled="!!form.to_headquarters">Le siège{{ form.to_headquarters ? ' (c\'est la destination)' : '' }}</option>
        <option v-else :value="null" disabled>Choisir…</option>
        <option v-for="d in senders" :key="d.id" :value="d.id" :disabled="d.id === form.to_department_id">{{ d.label }}{{ quotaText(d) }}</option>
      </select>
      <p v-if="sender?.location" class="mt-1 text-xs text-slate-600"><Icone nom="entreprise" taille="petite" class="inline align-text-bottom" /> {{ sender.location }}<template v-if="sender.own_address"> · collecte à son adresse ({{ sender.pickup_zone_name }})</template></p>
      <p v-if="form.to_headquarters && !form.department_id" class="mt-1 text-xs text-amber-700">Pour aller au siège, la course part d'un département : choisissez-le.</p>
      <p v-if="errors.department_id" class="field-error">{{ errors.department_id[0] }}</p>
    </div>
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
const KINDS = [
  { value: 'hq', label: 'Le siège' },
  { value: 'department', label: 'Un département' },
  { value: 'person', label: 'Une autre personne' },
]

watch(kind, (k) => {
  Object.assign(props.form, { to_headquarters: k === 'hq' ? true : null, to_department_id: k === 'department' ? props.form.to_department_id : null })
  // Vers le siège : la course part d'un département (le seul possible, choisi d'office)
  if (k === 'hq' && !props.form.department_id && props.senders.length === 1) props.form.department_id = props.senders[0].id
})

// Départ : le siège ou un département. Pas le siège quand le département est obligatoire ou que le compte est
// rattaché à des départements ; un département obligatoire pour aller au siège
const senderRequired = computed(() => !!props.settings.required || !!props.scope)
const startRequired = computed(() => senderRequired.value || !!props.form.to_headquarters)
watch(() => props.senders, (list) => {
  if (list.length === 1 && !props.form.department_id && senderRequired.value) props.form.department_id = list[0].id
  if (props.form.department_id && !list.some((d) => d.id === props.form.department_id)) props.form.department_id = null
}, { immediate: true })
</script>
