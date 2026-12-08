<template>
  <div class="space-y-4">
    <PageTabs :tabs="FLEET_TABS" />
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <h1 class="text-xl font-bold">Magasin</h1>
        <p class="text-sm text-slate-600">Pièces et consommables de l'atelier, casques, sacs de livraison, téléphones, outillage : ce qui entre, ce qui sort, ce qui reste.</p>
      </div>
      <button type="button" class="btn-primary" @click="edit(null)">+ Nouvel article</button>
    </div>

    <div v-if="summary" class="grid grid-cols-2 gap-3 md:grid-cols-4">
      <div class="card p-3"><p class="text-xs text-slate-600">Articles</p><p class="text-2xl font-bold tabular-nums">{{ summary.items }}</p></div>
      <button type="button" :class="['card p-3 text-left', summary.low ? 'ring-2 ring-amber-300' : '']" @click="toggleLow">
        <p class="text-xs text-slate-600">Stock bas</p><p :class="['text-2xl font-bold tabular-nums', summary.low ? 'text-amber-700' : '']">{{ summary.low }}</p>
      </button>
      <button type="button" :class="['card p-3 text-left', summary.out ? 'ring-2 ring-red-300' : '']" @click="toggleLow">
        <p class="text-xs text-slate-600">En rupture</p><p :class="['text-2xl font-bold tabular-nums', summary.out ? 'text-red-700' : '']">{{ summary.out }}</p>
      </button>
      <div class="card p-3"><p class="text-xs text-slate-600">Valeur du stock</p><p class="text-2xl font-bold tabular-nums">{{ money(summary.value) }}</p></div>
    </div>

    <div class="flex flex-wrap items-center gap-2">
      <button v-for="t in TABS" :key="t.value" type="button" :class="['btn', tab === t.value ? 'bg-slate-900 text-white' : 'bg-white border border-slate-300']" @click="tab = t.value">{{ t.label }}</button>
      <template v-if="tab === 'items'">
        <label class="sr-only" for="supply-search">Chercher un article</label>
        <input id="supply-search" v-model="q" type="search" class="input max-w-xs" placeholder="Nom ou référence">
        <label class="sr-only" for="supply-category">Catégorie</label>
        <select id="supply-category" v-model="category" class="input max-w-[14rem]">
          <option value="">Toutes les catégories</option>
          <option v-for="(label, value) in categories" :key="value" :value="value">{{ label }}</option>
        </select>
        <label class="flex items-center gap-1.5 text-sm"><input v-model="lowOnly" type="checkbox"> À réapprovisionner</label>
        <label class="flex items-center gap-1.5 text-sm"><input v-model="showArchived" type="checkbox"> Articles archivés</label>
      </template>
      <template v-else>
        <label class="sr-only" for="movement-item">Article</label>
        <select id="movement-item" v-model="movementItem" class="input max-w-xs">
          <option :value="null">Tous les articles</option>
          <option v-for="i in items" :key="i.id" :value="i.id">{{ i.name }}</option>
        </select>
        <label class="sr-only" for="movement-type">Mouvement</label>
        <select id="movement-type" v-model="movementType" class="input max-w-[15rem]">
          <option value="">Tous les mouvements</option>
          <option v-for="(label, value) in types" :key="value" :value="value">{{ label }}</option>
        </select>
      </template>
    </div>

    <!-- Articles -->
    <div v-if="tab === 'items'" class="card overflow-x-auto">
      <table class="w-full min-w-[56rem] text-left text-sm">
        <thead class="text-xs uppercase text-slate-600">
          <tr><th class="p-3">Article</th><th class="p-3">Catégorie</th><th class="p-3 text-right">En magasin</th><th class="p-3 text-right">Seuil</th><th class="p-3 text-right">Prix moyen</th><th class="p-3 text-right">Valeur</th><th class="p-3"><span class="sr-only">Actions</span></th></tr>
        </thead>
        <tbody>
          <tr v-for="i in visibleItems" :key="i.id" :class="['border-t border-slate-100', i.is_active ? '' : 'text-slate-500']">
            <td class="p-3">
              <p class="font-medium">{{ i.name }}<span v-if="!i.is_active" class="ml-2 rounded-full bg-slate-100 px-2 py-0.5 text-xs font-normal">archivé</span></p>
              <p v-if="i.reference || i.notes" class="text-xs text-slate-600">{{ [i.reference, i.notes].filter(Boolean).join(' · ') }}</p>
            </td>
            <td class="p-3">{{ i.category_label }}</td>
            <td class="whitespace-nowrap p-3 text-right tabular-nums">
              <span :class="['font-semibold', i.is_low ? (i.quantity <= 0 ? 'text-red-700' : 'text-amber-700') : '']">{{ i.quantity }}</span> {{ i.unit }}
              <span v-if="i.is_low" :class="['ml-1 rounded-full px-2 py-0.5 text-xs font-medium', i.quantity <= 0 ? 'bg-red-100 text-red-800' : 'bg-amber-100 text-amber-800']">{{ i.quantity <= 0 ? 'rupture' : 'bas' }}</span>
            </td>
            <td class="p-3 text-right tabular-nums">{{ i.low_stock_threshold ?? '—' }}</td>
            <td class="whitespace-nowrap p-3 text-right tabular-nums">{{ i.unit_cost ? money(i.unit_cost) : '—' }}</td>
            <td class="whitespace-nowrap p-3 text-right tabular-nums">{{ i.unit_cost ? money(i.value) : '—' }}</td>
            <td class="p-3">
              <div class="flex justify-end gap-1.5">
                <button type="button" class="btn-secondary" @click="startMove(i, 'receipt')"><Icone nom="entree" taille="petite" /> Entrée</button>
                <button type="button" class="btn-secondary" :disabled="i.quantity <= 0" @click="startMove(i, 'issue')"><Icone nom="sortie" taille="petite" /> Sortie</button>
                <button type="button" class="btn-secondary" @click="startMove(i, 'adjustment')">Inventaire</button>
                <button type="button" class="btn-secondary" :aria-label="`Modifier ${i.name}`" @click="edit(i)"><Icone nom="modifier" taille="petite" /></button>
              </div>
            </td>
          </tr>
          <tr v-if="!loading && !visibleItems.length">
            <td colspan="7" class="p-8 text-center text-slate-600">{{ items.length ? 'Aucun article ne correspond.' : 'Le magasin est vide : créez vos premiers articles (plaquettes, huile, casques, sacs de livraison, téléphones…).' }}</td>
          </tr>
        </tbody>
      </table>
    </div>

    <!-- Mouvements -->
    <template v-else>
      <div class="card overflow-x-auto">
        <table class="w-full min-w-[56rem] text-left text-sm">
          <thead class="text-xs uppercase text-slate-600">
            <tr><th class="p-3">Date</th><th class="p-3">Article</th><th class="p-3">Mouvement</th><th class="p-3 text-right">Quantité</th><th class="p-3 text-right">Reste</th><th class="p-3 text-right">Montant</th><th class="p-3">Détail</th><th class="p-3">Par</th></tr>
          </thead>
          <tbody>
            <tr v-for="m in movements" :key="m.id" class="border-t border-slate-100">
              <td class="p-3 font-mono text-xs">{{ dateTime(m.created_at) }}</td>
              <td class="p-3">{{ m.item }}</td>
              <td class="p-3"><span :class="['whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium', TYPE_STYLES[m.type]]">{{ m.type_label }}</span></td>
              <td :class="['p-3 text-right font-semibold tabular-nums', m.quantity_change < 0 ? 'text-red-700' : 'text-emerald-700']">{{ m.quantity_change > 0 ? '+' : '' }}{{ m.quantity_change }}</td>
              <td class="p-3 text-right tabular-nums">{{ m.quantity_after }} {{ m.unit }}</td>
              <td class="whitespace-nowrap p-3 text-right tabular-nums">{{ m.amount ? money(m.amount) : '—' }}</td>
              <td class="p-3">
                {{ [m.supplier, m.note].filter(Boolean).join(' · ') || '—' }}
                <button v-if="m.receipt_url" type="button" class="ml-1 inline-flex items-center gap-1 text-blue-700" @click="openReceipt(m)"><Icone nom="facture" taille="petite" /> Facture</button>
              </td>
              <td class="p-3">{{ m.user || '—' }}</td>
            </tr>
            <tr v-if="!loading && !movements.length"><td colspan="8" class="p-8 text-center text-slate-600">Aucun mouvement ici.</td></tr>
          </tbody>
        </table>
      </div>
      <div v-if="meta.last_page > 1" class="flex justify-center gap-2">
        <button type="button" class="btn-secondary" :disabled="page <= 1" @click="page--">Précédents</button>
        <span class="self-center text-sm text-slate-600">Page {{ page }} sur {{ meta.last_page }}</span>
        <button type="button" class="btn-secondary" :disabled="page >= meta.last_page" @click="page++">Suivants</button>
      </div>
    </template>

    <!-- Article : création, modification -->
    <Modal :open="formOpen" :title="draft.id ? 'Modifier l\'article' : 'Nouvel article'" @close="formOpen = false">
      <form class="space-y-3" @submit.prevent="save">
        <div><label class="label" for="item-name">Nom</label><input id="item-name" v-model="draft.name" class="input" maxlength="120" required placeholder="Ex. : plaquettes de frein avant, casque, sac isotherme"></div>
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="label" for="item-category">Catégorie</label>
            <select id="item-category" v-model="draft.category" class="input" required><option v-for="(label, value) in categories" :key="value" :value="value">{{ label }}</option></select>
          </div>
          <div>
            <label class="label" for="item-unit">Unité</label>
            <select id="item-unit" v-model="draft.unit" class="input" required><option v-for="u in units" :key="u" :value="u">{{ u }}</option></select>
          </div>
          <div><label class="label" for="item-reference">Référence</label><input id="item-reference" v-model="draft.reference" class="input" maxlength="60"></div>
          <div>
            <label class="label" for="item-threshold">Seuil d'alerte</label>
            <input id="item-threshold" v-model.number="draft.low_stock_threshold" type="number" min="0" class="input" placeholder="Aucun">
          </div>
          <div>
            <label class="label" for="item-cost">Prix d'achat à l'unité (F)</label>
            <input id="item-cost" v-model.number="draft.unit_cost" type="number" min="0" class="input">
          </div>
          <div v-if="!draft.id">
            <label class="label" for="item-quantity">Stock de départ</label>
            <input id="item-quantity" v-model.number="draft.quantity" type="number" min="0" class="input">
          </div>
        </div>
        <p v-if="draft.id" class="text-xs text-slate-600">Le prix se recalcule tout seul à chaque entrée chiffrée (moyenne des achats).</p>
        <div><label class="label" for="item-notes">Précisions</label><input id="item-notes" v-model="draft.notes" class="input" maxlength="255" placeholder="Ex. : pour les motos Haojue 125"></div>
        <label v-if="draft.id" class="flex items-center gap-2 text-sm"><input v-model="draft.is_active" type="checkbox"> Article en service (décochez pour l'archiver)</label>
        <button type="submit" class="btn-primary" :disabled="busy || !draft.name">{{ draft.id ? 'Enregistrer' : 'Créer l\'article' }}</button>
      </form>
    </Modal>

    <!-- Mouvement : entrée, sortie, perte, inventaire -->
    <Modal :open="!!moving" :title="moving ? `${MOVE_TITLES[move.type]} · ${moving.name}` : ''" @close="moving = null">
      <form v-if="moving" class="space-y-3" @submit.prevent="submitMove">
        <p class="text-sm text-slate-600">En magasin : <strong>{{ moving.quantity }} {{ moving.unit }}</strong></p>
        <div v-if="move.type !== 'receipt' && move.type !== 'adjustment'" class="flex gap-2">
          <button v-for="t in OUT_TYPES" :key="t.value" type="button" :class="['btn', move.type === t.value ? 'bg-slate-900 text-white' : 'bg-white border border-slate-300']" @click="move.type = t.value">{{ t.label }}</button>
        </div>
        <div>
          <label class="label" for="move-quantity">{{ move.type === 'adjustment' ? 'Quantité comptée' : 'Quantité' }} ({{ moving.unit }})</label>
          <input id="move-quantity" v-model.number="move.quantity" type="number" :min="move.type === 'adjustment' ? 0 : 1" class="input" required>
        </div>
        <template v-if="move.type === 'receipt'">
          <div class="grid grid-cols-2 gap-3">
            <div><label class="label" for="move-cost">Prix d'achat à l'unité (F)</label><input id="move-cost" v-model.number="move.unit_cost" type="number" min="0" class="input"></div>
            <div><label class="label" for="move-supplier">Fournisseur</label><input id="move-supplier" v-model="move.supplier" class="input" maxlength="120"></div>
          </div>
          <div>
            <label class="label" for="move-receipt">Facture (photo ou PDF)</label>
            <input id="move-receipt" type="file" accept="image/*,application/pdf" class="input" @change="move.receipt = $event.target.files[0] || null">
          </div>
        </template>
        <div>
          <label class="label" for="move-note">{{ NOTE_LABELS[move.type] }}</label>
          <input id="move-note" v-model="move.note" class="input" maxlength="255" :required="move.type === 'issue' || move.type === 'loss'" :placeholder="NOTE_HINTS[move.type]">
        </div>
        <button type="submit" class="btn-primary" :disabled="busy">Enregistrer</button>
      </form>
    </Modal>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import http, { apiErrorMessage } from '../../bootstrap/axios'
import Modal from '../../components/Modal.vue'
import PageTabs from '../../components/PageTabs.vue'
import Icone from '../../components/ui/Icone.vue'
import { authImage } from '../../composables/useAuthImage'
import { useToastStore } from '../../stores/toasts'
import { dateTime, money } from '../../utils/format'
import { FLEET_TABS } from '../../utils/pageTabs'

const TABS = [{ value: 'items', label: 'Articles' }, { value: 'movements', label: 'Mouvements' }]
const OUT_TYPES = [{ value: 'issue', label: 'Sortie' }, { value: 'loss', label: 'Perte ou casse' }]
const MOVE_TITLES = { receipt: 'Entrée', issue: 'Sortie', loss: 'Perte ou casse', adjustment: 'Inventaire' }
const NOTE_LABELS = { receipt: 'Précisions', issue: 'Motif', loss: 'Ce qui s\'est passé', adjustment: 'Précisions' }
const NOTE_HINTS = { receipt: '', issue: 'Ex. : moto AB-4521-CI, remis à Koffi', loss: 'Ex. : cassé au montage', adjustment: 'Ex. : inventaire de fin de mois' }
const TYPE_STYLES = { receipt: 'bg-emerald-100 text-emerald-800', issue: 'bg-sky-100 text-sky-800', loss: 'bg-red-100 text-red-800', adjustment: 'bg-slate-100 text-slate-700' }

const route = useRoute()
const toasts = useToastStore()
const tab = ref('items')
const items = ref([])
const summary = ref(null)
const categories = ref({})
const units = ref([])
const loading = ref(false)
const busy = ref(false)
const q = ref('')
const category = ref('')
// Lien de l'alerte « stock bas » : la liste s'ouvre sur les articles à réapprovisionner
const lowOnly = ref(route.query.filtre === 'bas')
const showArchived = ref(false)

const movements = ref([])
const meta = ref({ last_page: 1 })
const types = ref({})
const page = ref(1)
const movementItem = ref(null)
const movementType = ref('')

const formOpen = ref(false)
const draft = reactive({})
const moving = ref(null)
const move = reactive({})

const visibleItems = computed(() => {
  const needle = q.value.trim().toLowerCase()
  return items.value.filter((i) => (showArchived.value || i.is_active)
    && (!category.value || i.category === category.value)
    && (!lowOnly.value || i.is_low)
    && (!needle || `${i.name} ${i.reference || ''}`.toLowerCase().includes(needle)))
})

function toggleLow() {
  tab.value = 'items'
  lowOnly.value = !lowOnly.value
}

async function load() {
  loading.value = true
  try {
    const { data } = await http.get('/supplies')
    items.value = data.data
    summary.value = data.summary
    categories.value = data.categories
    units.value = data.units
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    loading.value = false
  }
}

async function loadMovements() {
  loading.value = true
  try {
    const { data } = await http.get('/supplies/movements', { params: { item: movementItem.value || undefined, type: movementType.value || undefined, page: page.value } })
    movements.value = data.data
    meta.value = data.meta
    types.value = data.types
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    loading.value = false
  }
}
watch(tab, (value) => { if (value === 'movements') loadMovements() })
watch([movementItem, movementType], () => { if (page.value === 1) loadMovements(); else page.value = 1 })
watch(page, loadMovements)

function edit(item) {
  Object.assign(draft, item
    ? { id: item.id, name: item.name, category: item.category, unit: item.unit, reference: item.reference, low_stock_threshold: item.low_stock_threshold, unit_cost: item.unit_cost, notes: item.notes, is_active: item.is_active }
    : { id: null, name: '', category: 'part', unit: 'pièce', reference: '', low_stock_threshold: null, unit_cost: null, notes: '', is_active: true, quantity: null })
  formOpen.value = true
}

// Champ numérique vidé : Vue donne une chaîne vide, l'API attend rien
const number = (value) => (value === '' || value === null || value === undefined ? null : value)

async function save() {
  busy.value = true
  try {
    const payload = { ...draft, low_stock_threshold: number(draft.low_stock_threshold), unit_cost: number(draft.unit_cost), quantity: number(draft.quantity) }
    if (draft.id) await http.patch(`/supplies/${draft.id}`, payload)
    else await http.post('/supplies', payload)
    toasts.success(draft.id ? 'Article enregistré.' : 'Article créé.')
    formOpen.value = false
    load()
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    busy.value = false
  }
}

function startMove(item, type) {
  Object.assign(move, { type, quantity: type === 'adjustment' ? item.quantity : null, unit_cost: null, supplier: '', note: '', receipt: null })
  moving.value = item
}

async function submitMove() {
  busy.value = true
  try {
    const form = new FormData()
    form.append('type', move.type)
    form.append('quantity', move.quantity)
    if (move.note) form.append('note', move.note)
    if (move.type === 'receipt') {
      if (number(move.unit_cost) !== null) form.append('unit_cost', move.unit_cost)
      if (move.supplier) form.append('supplier', move.supplier)
      if (move.receipt) form.append('receipt', move.receipt)
    }
    const { data } = await http.post(`/supplies/${moving.value.id}/movements`, form)
    toasts.success(data.movement ? `${data.movement.type_label} : il reste ${data.data.quantity} ${data.data.unit} en magasin.` : 'Le compte est bon : rien à corriger.')
    moving.value = null
    load()
    if (tab.value === 'movements') loadMovements()
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    busy.value = false
  }
}

async function openReceipt(movement) {
  try {
    window.open(await authImage(movement.receipt_url), '_blank', 'noopener')
  } catch (e) {
    toasts.error(apiErrorMessage(e, 'Facture introuvable.'))
  }
}

onMounted(load)
</script>
