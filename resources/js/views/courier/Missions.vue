<template>
  <div class="space-y-4">
    <!-- Pointage d'arrivée sur le lieu de début : met en service -->
    <ShiftCard @clocked="clocked" />

    <!-- Disponibilité : une ligne fine, la place est pour les missions -->
    <button
      :class="['tap flex w-full items-center gap-3 rounded-2xl px-4 py-2.5 text-left transition', available ? 'bg-emerald-600 text-white' : 'bg-white ring-1 ring-slate-200']"
      :aria-pressed="available"
      @click="toggleAvailability"
    >
      <span :class="['h-6 w-11 shrink-0 rounded-full p-0.5 transition', available ? 'bg-white/30' : 'bg-slate-200']">
        <span :class="['block h-5 w-5 rounded-full bg-white shadow transition', available ? 'translate-x-5' : '']" />
      </span>
      <span class="flex-1 whitespace-nowrap font-semibold">{{ available ? 'En service' : 'Hors service' }}</span>
      <span :class="['truncate text-xs', available ? 'text-white/80' : 'text-slate-600']">{{ available ? 'Vous recevez des missions' : 'Touchez pour commencer' }}</span>
    </button>

    <!-- Véhicule du jour : état des lieux à faire, entretien à prévoir -->
    <template v-if="vehicle">
      <div v-if="vehicle.vehicle && vehicle.check_needed" class="rounded-2xl bg-indigo-50 p-4 ring-1 ring-indigo-200">
        <p class="font-semibold text-indigo-900"><Icone :nom="VEHICLE_TYPES[vehicle.vehicle.type]?.icon || 'vehicule'" taille="normale" class="inline" /> Votre véhicule du jour : {{ vehicle.vehicle.plate }}</p>
        <p class="text-sm text-indigo-800">{{ vehicle.vehicle.name }} · dernier relevé {{ km(vehicle.vehicle.odometer) }}</p>
        <RouterLink to="/livreur/vehicule/etat-des-lieux" class="m-btn-primary mt-3"><Icone nom="controle" />Faire l'état des lieux{{ vehicle.blocks_service ? ' pour commencer' : '' }}</RouterLink>
      </div>
      <RouterLink v-else-if="!vehicle.vehicle && vehicle.free" to="/livreur/vehicule/etat-des-lieux" class="tap block rounded-2xl bg-indigo-50 p-4 ring-1 ring-indigo-200">
        <span class="block font-semibold text-indigo-900"><Icone nom="cle" taille="normale" class="inline" /> Prendre un véhicule pour la journée</span>
        <span class="block text-sm text-indigo-800">{{ vehicle.free }} véhicule{{ vehicle.free > 1 ? 's' : '' }} libre{{ vehicle.free > 1 ? 's' : '' }} · état des lieux en 1 minute →</span>
      </RouterLink>
      <p v-if="vehicle.problems?.length" class="rounded-2xl bg-red-50 p-4 text-sm text-red-800 ring-1 ring-red-200"><Icone nom="refus" taille="petite" class="inline" /> Votre véhicule ne peut pas rouler : {{ vehicle.problems.join(', ') }}. Voyez avec l'agence.</p>
      <div v-if="vehicle.maintenance" class="rounded-2xl bg-amber-50 p-4 text-amber-900 ring-1 ring-amber-200">
        <p class="font-semibold"><Icone :nom="vehicle.maintenance.icon || 'atelier'" taille="normale" class="inline" /> {{ vehicle.maintenance.label }} {{ remainingText(vehicle.maintenance) }}</p>
        <p class="text-sm">Prévenez l'agence pour prendre rendez-vous au garage.</p>
      </div>
    </template>

    <p v-if="fieldEventQueue.pending.length" class="rounded-xl bg-sky-50 text-sky-800 text-sm px-4 py-3">
      <Icone nom="sablier" taille="petite" class="inline" /> {{ fieldEventQueue.pending.length }} signalement{{ fieldEventQueue.pending.length > 1 ? 's' : '' }} en attente de réseau : envoi automatique dès que possible.
    </p>
    <RouterLink v-for="e in openEvents" :key="e.id" :to="`/livreur/evenements/${e.id}`" class="tap block rounded-2xl bg-orange-50 ring-1 ring-orange-200 p-4 active:bg-orange-100">
      <span class="block font-semibold text-orange-900"><Icone :nom="e.icon || 'alerte'" taille="normale" class="inline" /> {{ e.type_label }} · {{ e.status === 'taken' ? 'pris en charge par l\'agence' : 'envoyé à l\'agence' }}</span>
      <span class="block text-sm text-orange-800">{{ e.status === 'open' ? 'En attente de réponse' : 'Voir l\'échange' }} · « C'est réglé » quand vous reprenez →</span>
    </RouterLink>
    <FieldEventSheet :open="reporting" @close="reporting = false" @sent="fieldEventSent" />

    <InstallBanner app="livreur" />

    <!-- Mise à disposition (MAD) : chez quel client aujourd'hui -->
    <div v-if="mad" class="rounded-2xl bg-violet-50 ring-1 ring-violet-200 p-4 text-violet-900">
      <p class="font-semibold">Aujourd'hui, vous êtes à la disposition de {{ mad.merchant }}</p>
      <p class="text-sm">
        {{ mad.reserved_now ? 'Ses courses vous sont confiées en priorité' : 'Pas en ce moment' }}<template v-if="mad.from"> · {{ mad.from }}–{{ mad.to }}</template>.
      </p>
    </div>

    <!-- Livraisons confiées mais prévues un autre jour : cachées, à voir avec l'agence -->
    <p v-if="otherDays" class="rounded-2xl bg-slate-100 px-4 py-3 text-sm text-slate-700">
      <Icone nom="date" taille="petite" class="inline" /> {{ otherDays }} livraison{{ otherDays > 1 ? 's' : '' }} prévue{{ otherDays > 1 ? 's' : '' }} un autre jour ne {{ otherDays > 1 ? 'sont' : 'est' }} pas affichée{{ otherDays > 1 ? 's' : '' }} : voyez avec l'agence.
    </p>

    <!-- Invitation à activer les notifications push -->
    <div v-if="showPushInvite" class="rounded-2xl bg-amber-50 ring-1 ring-amber-200 p-4 space-y-2">
      <p class="font-semibold text-amber-900"><Icone nom="notifications" taille="normale" class="inline" /> Soyez prévenu même téléphone en veille</p>
      <p class="text-sm text-amber-900">Nouvelles missions et consignes de l'agence, sans garder l'application ouverte.</p>
      <p v-if="push.error" class="text-sm text-red-600">{{ push.error }}</p>
      <div class="flex gap-2">
        <button type="button" class="m-btn-primary py-2" :disabled="push.busy" @click="enablePush">Activer les notifications</button>
        <button type="button" class="m-btn-secondary w-auto px-4 py-2" @click="dismissPushInvite">Plus tard</button>
      </div>
    </div>

    <!-- Bons de retour à remettre aux clients -->
    <RouterLink v-for="s in returnSlips" :key="s.id" :to="`/livreur/retours/${s.id}`" class="tap block rounded-2xl bg-rose-600 text-white p-4 active:bg-rose-700">
      <span class="block font-semibold"><Icone nom="bon-retour" taille="normale" class="inline" /> {{ s.orders_count }} colis à rendre à {{ s.merchant.business_name }}</span>
      <span class="block text-sm text-white/80">Bon {{ s.reference }} · faites signer le client à la remise →</span>
    </RouterLink>

    <!-- Consignes de l'agence non lues -->
    <RouterLink v-if="messages.unread" to="/livreur/messages" class="tap block rounded-2xl bg-sky-600 text-white p-4 font-semibold active:bg-sky-700">
      <Icone nom="message" taille="normale" class="inline" /> {{ messages.unread }} consigne{{ messages.unread > 1 ? 's' : '' }} de l'agence à lire →
    </RouterLink>

    <!-- À verser -->
    <RouterLink v-if="wallet && wallet.cash_in_hand !== 0" to="/livreur/caisse" class="block m-card p-4 active:bg-slate-50">
      <div class="flex justify-between items-center">
        <span class="inline-flex items-center gap-1.5 text-slate-600"><Icone nom="argent" />{{ wallet.cash_in_hand > 0 ? 'À verser à la caisse' : 'La caisse vous doit' }}</span>
        <span class="font-bold text-lg">{{ money(Math.abs(wallet.cash_in_hand)) }}</span>
      </div>
    </RouterLink>

    <!-- Prochain arrêt de l'itinéraire organisé : où aller maintenant, sans ouvrir l'itinéraire entre deux arrêts -->
    <div v-if="nextStop" class="m-card overflow-hidden">
      <RouterLink :to="stopLink(nextStop)" class="tap flex items-start gap-3 p-4 active:bg-slate-50">
        <span :class="['grid h-11 w-11 shrink-0 place-items-center rounded-full text-lg font-bold text-white', nextStop.is_express ? 'bg-red-600' : 'bg-[var(--app-color)]']" :aria-label="`Arrêt ${nextStop.number}`">{{ nextStop.number }}</span>
        <span class="min-w-0 flex-1">
          <span class="block text-xs font-bold uppercase tracking-wide text-slate-600">Prochain arrêt<template v-if="stopsLeft.length > 1"> · {{ stopsLeft.length - 1 }} ensuite</template></span>
          <span class="block truncate text-[17px] font-bold">{{ stopNames(nextStop) }}</span>
          <span class="block text-sm font-medium text-slate-800"><template v-for="(t, k) in stopTasks(nextStop)" :key="t.icon"><template v-if="k"> · </template><Icone :nom="t.icon" taille="petite" class="inline" /> {{ t.text }}</template></span>
          <span class="block truncate text-sm text-slate-600"><Icone nom="adresse" taille="petite" class="inline" /> {{ nextStop.zone }}<template v-if="nextStop.address"> · {{ nextStop.address }}</template></span>
          <span class="mt-1 flex flex-wrap items-center gap-1.5 text-xs">
            <span v-if="nextStop.is_express" class="inline-flex items-center gap-1 rounded-full bg-red-100 px-2 py-0.5 font-semibold text-red-700"><Icone nom="rapide" taille="petite" />Express</span>
            <span v-if="nextStop.in_progress" class="rounded-full bg-indigo-100 px-2 py-0.5 font-semibold text-indigo-800">En route</span>
            <span v-if="nextStop.inserted" class="rounded-full bg-sky-100 px-2 py-0.5 text-sky-800">Nouvel arrêt</span>
            <span v-if="nextMeters !== null" class="text-slate-600">à {{ meters(nextMeters) }} à vol d'oiseau</span>
          </span>
        </span>
        <span class="text-xl text-slate-400" aria-hidden="true">›</span>
      </RouterLink>
      <div class="grid grid-cols-2 gap-2 px-4 pb-4">
        <a v-if="stopDirections(nextStop)" :href="stopDirections(nextStop)" target="_blank" rel="noopener" class="m-btn-primary py-3"><Icone nom="trajet" />Y aller</a>
        <RouterLink to="/livreur/itineraire" :class="['m-btn-secondary py-3', stopDirections(nextStop) ? '' : 'col-span-2']"><Icone nom="itineraire" />Itinéraire</RouterLink>
      </div>
      <!-- Arrêt fait avant un autre qui le précédait : réorganiser la suite est proposé -->
      <RouterLink v-if="route.off_route" to="/livreur/itineraire" class="tap block bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900 active:bg-amber-100">
        Vous n'avez pas suivi l'ordre prévu : réorganiser la suite depuis votre position →
      </RouterLink>
    </div>

    <!-- Mon itinéraire : tous les arrêts dans l'ordre (ramassages, livraisons, retours), sur son écran -->
    <RouterLink v-else-if="missions.length" to="/livreur/itineraire" class="tap flex items-center gap-3 rounded-2xl bg-[var(--app-color)] p-4 text-white shadow-md active:opacity-90">
      <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-white/20" aria-hidden="true"><Icone nom="itineraire" taille="grande" /></span>
      <span class="min-w-0 flex-1">
        <span class="block text-[17px] font-bold">Mon itinéraire</span>
        <span class="block truncate text-[13px] text-white/90">{{ itineraryText }}</span>
      </span>
      <span class="text-2xl" aria-hidden="true">›</span>
    </RouterLink>

    <!-- À ramasser (ou à collecter), à livrer, à retourner : trois grandes tuiles -->
    <div class="grid grid-cols-3 gap-2" role="tablist" aria-label="Missions">
      <button
        v-for="t in tabs" :key="t.value" type="button" role="tab" :aria-selected="tab === t.value"
        :class="['tap flex min-h-[104px] flex-col items-center justify-center gap-1 rounded-2xl border-2 bg-white px-1 shadow-sm', tab === t.value ? 'border-[var(--app-color)]' : 'border-transparent']"
        @click="tab = t.value"
      >
        <Icone :nom="t.icon" taille="geante" />
        <span :class="['whitespace-nowrap text-[15px] leading-tight', tab === t.value ? 'font-bold text-[var(--app-color)]' : 'font-semibold text-slate-900']">{{ t.label }}</span>
        <span :class="['text-[13px]', count(t.value) ? 'font-semibold text-slate-700' : 'text-slate-600']">{{ count(t.value) }} à faire</span>
      </button>
    </div>

    <p v-if="stale" class="rounded-xl bg-amber-50 text-amber-800 text-sm px-4 py-3">
      Hors ligne : voici vos missions telles qu'elles étaient à la dernière connexion.
    </p>

    <p v-if="tab === 'pickup' && !error && !loading" class="px-1 text-xs text-slate-600">
      Ramassages du jour et en avance. Un colis en retard revient ici quand sa nouvelle date est fixée.
    </p>
    <p v-if="loading" class="text-center text-slate-400 py-8">Chargement…</p>
    <div v-else-if="error && !missions.length" class="text-center py-8 space-y-3">
      <p class="text-slate-600">{{ error }}</p>
      <button class="m-btn m-btn-secondary" @click="load">Réessayer</button>
    </div>
    <EmptyState
      v-else-if="!visible.length"
      icon="livre"
      :title="tab === 'pickup' ? 'Aucun ramassage en attente' : tab === 'delivery' ? 'Aucune livraison en attente' : 'Aucun retour'"
      text="Les nouvelles missions apparaissent ici automatiquement."
    />

    <!-- Plusieurs colis chez la même boutique : une seule mission ; livraisons d'un même lot à la suite -->
    <template v-for="c in cards" :key="c.key">
      <p v-if="c.lotHeader" class="px-1 pt-1 text-xs font-bold uppercase tracking-wide text-slate-600">Lot · {{ c.lotHeader.name }} ({{ c.lotHeader.count }})</p>
      <RouterLink v-if="c.group" :to="`/livreur/ramassage/${c.key}`" class="block m-card p-4 active:bg-slate-50">
        <div class="flex items-start gap-3">
          <span class="h-11 w-11 shrink-0 rounded-xl grid place-items-center text-indigo-800 bg-indigo-100"><Icone nom="marchand" taille="grande" /></span>
          <div class="flex-1 min-w-0">
            <p class="font-semibold truncate">{{ c.first.order.merchant?.business_name || c.first.order.pickup.contact_name }} : {{ c.missions.length }} colis</p>
            <p class="text-sm text-slate-600 truncate"><Icone nom="adresse" taille="petite" class="inline" /> {{ c.first.order.pickup.zone_name }} · {{ c.first.order.pickup.address }}</p>
            <div class="flex flex-wrap items-center gap-2 mt-2">
              <span v-if="c.toAccept" class="rounded-full bg-amber-100 text-amber-800 text-xs font-semibold px-2 py-0.5">{{ c.toAccept }} à accepter</span>
              <span v-if="c.started" class="rounded-full bg-indigo-100 text-indigo-800 text-xs font-semibold px-2 py-0.5">En route</span>
              <span v-if="c.offline" class="inline-flex items-center gap-1 rounded-full bg-sky-100 text-sky-800 text-xs font-semibold px-2 py-0.5"><Icone nom="sablier" taille="petite" />À envoyer</span>
              <span v-if="c.express" class="inline-flex items-center gap-1 rounded-full bg-red-100 text-red-700 text-xs font-semibold px-2 py-0.5"><Icone nom="rapide" taille="petite" />Express</span>
              <span v-if="c.gain" class="inline-flex items-center gap-1 rounded-full bg-emerald-100 text-emerald-800 text-xs font-semibold px-2 py-0.5" title="Votre gain prévu"><Icone nom="gain" taille="petite" />+ {{ money(c.gain) }}</span>
            </div>
          </div>
          <span class="text-slate-400 text-xl">›</span>
        </div>
      </RouterLink>
      <RouterLink v-else :to="`/livreur/missions/${c.first.id}`" class="block m-card p-4 active:bg-slate-50">
        <div class="flex items-start gap-3">
          <span :class="['h-11 w-11 shrink-0 rounded-xl grid place-items-center', c.first.type === 'pickup' ? 'bg-indigo-100 text-indigo-800' : c.first.type === 'delivery' ? 'bg-blue-100 text-blue-800' : 'bg-rose-100 text-rose-800']">
            <Icone :nom="c.first.type === 'pickup' ? 'ramasser' : c.first.type === 'delivery' ? 'livrer' : 'retourner'" taille="grande" />
          </span>
          <div class="flex-1 min-w-0">
            <p class="font-semibold truncate">
              {{ c.first.type === 'pickup' ? c.first.order.merchant?.business_name : (c.first.order.recipient.name || c.first.order.recipient.phone) }}
              <span v-if="c.first.unread_messages" class="ml-1 inline-flex items-center gap-1 rounded-full bg-sky-600 px-2 py-0.5 text-xs text-white"><Icone nom="message" taille="petite" />{{ c.first.unread_messages }}</span>
            </p>
            <p class="text-sm text-slate-600 truncate">
              <Icone nom="adresse" taille="petite" class="inline" /> {{ c.first.type === 'pickup' ? c.first.order.pickup.zone_name : c.first.order.delivery.zone_name }}
              · {{ c.first.type === 'pickup' ? c.first.order.pickup.address : c.first.order.delivery.address }}
            </p>
            <div class="flex flex-wrap items-center gap-2 mt-2">
              <span v-if="c.first.status === 'assigned'" class="rounded-full bg-amber-100 text-amber-800 text-xs font-semibold px-2 py-0.5">Nouvelle · à accepter</span>
              <StatusBadge v-else :status="c.first.order.status" :label="c.first.order.status_label" />
              <span v-if="c.first.offline" class="inline-flex items-center gap-1 rounded-full bg-sky-100 text-sky-800 text-xs font-semibold px-2 py-0.5"><Icone nom="sablier" taille="petite" />À envoyer</span>
              <span v-if="c.first.order.package.is_express" class="inline-flex items-center gap-1 rounded-full bg-red-100 text-red-700 text-xs font-semibold px-2 py-0.5"><Icone nom="rapide" taille="petite" />Express</span>
              <span v-if="c.first.order.billed_monthly" :class="['rounded-full text-xs font-semibold px-2 py-0.5', c.first.order.activity === 'mad' ? 'bg-violet-100 text-violet-800' : 'bg-amber-100 text-amber-800']">{{ c.first.order.activity_label }}</span>
              <span v-if="c.first.order.is_shipping && c.first.type === 'delivery'" class="inline-flex items-center gap-1 rounded-full bg-indigo-100 text-indigo-800 text-xs font-semibold px-2 py-0.5"><Icone nom="expedition" taille="petite" />À expédier</span>
              <span v-if="c.first.gain" class="inline-flex items-center gap-1 rounded-full bg-emerald-100 text-emerald-800 text-xs font-semibold px-2 py-0.5" title="Votre gain prévu"><Icone nom="gain" taille="petite" />+ {{ money(c.first.gain) }}</span>
            </div>
          </div>
          <span v-if="c.first.type === 'delivery' && c.first.order.amounts.cod_amount" class="font-bold whitespace-nowrap">{{ money(c.first.order.amounts.cod_amount) }}</span>
        </div>
      </RouterLink>
    </template>

    <!-- Sous les missions : mon véhicule, et signaler un problème (aussi dans Profil) -->
    <div class="grid grid-cols-2 gap-2 pt-2">
      <RouterLink v-if="vehicle?.vehicle && !vehicle.check_needed" to="/livreur/vehicule" class="tap rounded-2xl bg-white p-3 ring-1 ring-slate-200 active:bg-slate-50">
        <span class="block font-semibold"><Icone :nom="VEHICLE_TYPES[vehicle.vehicle.type]?.icon || 'vehicule'" taille="normale" class="inline" /> {{ vehicle.vehicle.plate }}</span>
        <span class="block text-sm text-slate-600">Mon véhicule</span>
      </RouterLink>
      <button type="button" :class="['tap rounded-2xl bg-white p-3 text-left ring-1 ring-slate-200 active:bg-slate-50', vehicle?.vehicle && !vehicle.check_needed ? '' : 'col-span-2']" @click="reporting = true">
        <span class="block font-semibold text-slate-800"><Icone nom="alerte" taille="normale" class="inline" /> Signaler un problème</span>
        <span class="block text-sm text-slate-600">Panne, accident, contrôle…</span>
      </button>
    </div>
  </div>
</template>

<script setup>
import Icone from '../../components/ui/Icone.vue'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import http, { apiErrorMessage } from '../../bootstrap/axios'
import { cachedGet } from '../../composables/useCachedApi'
import { withPending } from '../../composables/useOfflineQueue'
import { useToastStore } from '../../stores/toasts'
import StatusBadge from '../../components/StatusBadge.vue'
import EmptyState from '../../components/mobile/EmptyState.vue'
import InstallBanner from '../../components/mobile/InstallBanner.vue'
import FieldEventSheet from '../../components/courier/FieldEventSheet.vue'
import ShiftCard from '../../components/courier/ShiftCard.vue'
import { fieldEventQueue } from '../../composables/useFieldEvents'
import { VEHICLE_TYPES, km, remainingText } from '../../utils/vehicles'
import { useAuthStore } from '../../stores/auth'
import { useNotificationStore } from '../../stores/notifications'
import { currentPosition } from '../../composables/useGeolocation'
import { useCourierMessageStore } from '../../stores/courierMessages'
import { enablePush, initPush, push } from '../../composables/usePush'
import { money } from '../../utils/format'
import { stopDirections, stopNames, stopTasks } from '../../utils/routeStops'
import { meters } from '../../utils/shifts'

const auth = useAuthStore()
const notifications = useNotificationStore()
const toasts = useToastStore()
const missions = ref([])
const wallet = ref(null)
const returnSlips = ref([])
const loading = ref(true)
const stale = ref(false)
const error = ref('')
const available = ref(auth.user?.courier?.is_available ?? false)
const tab = ref('pickup')
// Distribution, mise à disposition seulement : on collecte, on ne ramasse pas
const collects = computed(() => {
  const pickups = missions.value.filter((m) => m.type === 'pickup')
  return pickups.length > 0 && pickups.every((m) => ['distribution', 'mad'].includes(m.order?.activity))
})
const tabs = computed(() => [
  { value: 'pickup', label: collects.value ? 'À collecter' : 'À ramasser', icon: 'ramasser' },
  { value: 'delivery', label: 'À livrer', icon: 'livrer' },
  { value: 'return', label: 'À retourner', icon: 'retourner' },
])
const itineraryText = computed(() => {
  const n = (type) => missions.value.filter((m) => m.type === type).length
  return [[n('pickup'), collects.value ? 'collecte' : 'ramassage'], [n('delivery'), 'livraison'], [n('return'), 'retour']]
    .filter(([k]) => k).map(([k, w]) => `${k} ${w}${k > 1 ? 's' : ''}`).join(', ')
})

// Livraisons d'un même lot (distribution ponctuelle) à la suite, les autres ensuite
const visible = computed(() => {
  const list = missions.value.filter((m) => m.type === tab.value)
  // Tournée organisée : l'ordre choisi par le livreur (donné par le serveur) prime
  if (tab.value !== 'delivery' || list.some((m) => m.route_position)) return list
  const lotOf = (m) => m.order.lot?.id ?? 0
  return [...list].sort((a, b) => (lotOf(a) === lotOf(b) ? 0 : lotOf(a) === 0 ? 1 : lotOf(b) === 0 ? -1 : lotOf(a) - lotOf(b)))
})
const mad = ref(null)
const otherDays = ref(0)
const vehicle = ref(null)
// Événements terrain signalés et pas encore réglés
const reporting = ref(false)
const openEvents = ref([])
async function loadEvents() {
  openEvents.value = ((await http.get('/courier/field-events').catch(() => null))?.data.data || []).filter((e) => e.status !== 'resolved')
}
function fieldEventSent(result) {
  if (result.offline) {
    toasts.success('Pas de réseau : le signalement partira dès que possible.')
    return
  }
  toasts.success('Signalement envoyé : l\'agence est prévenue.')
  if (result.data?.capacity !== 'continue') {
    available.value = false
    if (auth.user.courier) auth.user.courier.is_available = false
  }
  loadEvents()
  load()
}
// Ramassages : colis d'une même boutique (même adresse) regroupés en une carte
const cards = computed(() => {
  const groups = new Map()
  for (const m of visible.value) {
    const key = m.type === 'pickup' && m.pickup_group ? m.pickup_group : `m${m.id}`
    if (!groups.has(key)) groups.set(key, [])
    groups.get(key).push(m)
  }
  const lotCount = (id) => visible.value.filter((m) => m.order.lot?.id === id).length
  let previousLot = null
  return [...groups].map(([key, list]) => {
    const lot = list[0].type === 'delivery' ? list[0].order.lot : null
    const header = lot && lot.id !== previousLot && lotCount(lot.id) > 1 ? { name: lot.name, count: lotCount(lot.id) } : null
    previousLot = lot?.id ?? null
    return {
      lotHeader: header,
      key,
      group: list.length > 1,
      first: list[0],
      missions: list,
      toAccept: list.filter((m) => m.status === 'assigned').length,
      started: list.some((m) => m.order.status === 'pickup_in_progress'),
      offline: list.some((m) => m.offline),
      express: list.some((m) => m.order.package.is_express),
      gain: list.reduce((sum, m) => sum + (m.gain || 0), 0),
    }
  })
})
const count = (type) => missions.value.filter((m) => m.type === type).length

// Itinéraire organisé : son prochain arrêt, affiché au-dessus des missions (gardé pour le hors-ligne)
const ROUTE_CACHE = 'cache:/courier/route'
const route = ref(null)
async function loadRoute() {
  try {
    const here = await currentPosition(4000)
    const { data } = await http.get('/courier/route', { params: here || {} })
    route.value = data.data
    try { localStorage.setItem(ROUTE_CACHE, JSON.stringify(data.data)) } catch { /* stockage indisponible */ }
  } catch (e) {
    try { route.value = e.response ? null : JSON.parse(localStorage.getItem(ROUTE_CACHE)) } catch { route.value = null }
  }
}
// Arrêts encore à faire d'après la liste des missions (hors ligne, l'itinéraire gardé peut dater)
const stopsLeft = computed(() => {
  const todo = new Set(missions.value.filter((m) => !m.offline).map((m) => m.id))
  return route.value?.organized ? route.value.stops.filter((s) => s.assignment_ids.some((id) => todo.has(id))) : []
})
const nextStop = computed(() => stopsLeft.value.find((s) => s.number === route.value.next) || stopsLeft.value[0] || null)
const nextMeters = computed(() => (nextStop.value?.number === route.value?.next ? route.value.next_meters ?? null : null))
// Plusieurs colis à ramasser chez la même boutique : l'écran du lot ; sinon la mission
function stopLink(stop) {
  const mission = missions.value.find((m) => stop.assignment_ids.includes(m.id))
  const group = mission?.type === 'pickup' && mission.pickup_group
  return group && missions.value.filter((m) => m.pickup_group === group).length > 1 ? `/livreur/ramassage/${group}` : `/livreur/missions/${stop.assignment_ids[0]}`
}

async function load() {
  try {
    const [m, w, r] = await Promise.all([cachedGet('/courier/missions'), cachedGet('/courier/wallet'), cachedGet('/courier/return-slips').catch(() => null)])
    returnSlips.value = r?.data.data || []
    missions.value = withPending(m.data.data)
    messages.setUnread(m.data.meta?.unread_messages)
    mad.value = m.data.meta?.mad || null
    otherDays.value = m.data.meta?.other_days || 0
    vehicle.value = m.data.meta?.vehicle || null
    wallet.value = w.data.data
    stale.value = m.stale || w.stale
    error.value = ''
  } catch (e) {
    error.value = apiErrorMessage(e, 'Impossible de charger vos missions.')
  } finally {
    loading.value = false
  }
  loadRoute()
  if (!count(tab.value)) tab.value = ['pickup', 'delivery', 'return'].find((t) => count(t)) || tab.value
}

// Pointage fait : le livreur est en service (sauf état des lieux du véhicule à faire)
function clocked(isAvailable) {
  available.value = isAvailable
  if (auth.user.courier) auth.user.courier.is_available = isAvailable
  load()
}

async function toggleAvailability() {
  try {
    const position = await currentPosition()
    const { data } = await http.patch('/courier/status', { is_available: !available.value, ...(position || {}) })
    available.value = data.data.is_available
    if (auth.user.courier) auth.user.courier.is_available = available.value
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  }
}

// Nouvelle mission reçue en temps réel
const messages = useCourierMessageStore()

// Invitation masquée 3 jours après « Plus tard »
const pushInviteHiddenUntil = ref(Number((() => { try { return localStorage.getItem('push-invite-hidden') } catch { return 0 } })() || 0))
const showPushInvite = computed(() => push.checked && push.supported && push.serverEnabled && !push.subscribed
  && push.permission !== 'denied' && Date.now() > pushInviteHiddenUntil.value)
function dismissPushInvite() {
  pushInviteHiddenUntil.value = Date.now() + 3 * 86400000
  try { localStorage.setItem('push-invite-hidden', String(pushInviteHiddenUntil.value)) } catch { /* stockage indisponible */ }
}

watch(() => notifications.unread, () => {
  load()
  loadEvents()
})

// Actions faites hors connexion envoyées : liste rechargée
window.addEventListener('offline-synced', load)
onBeforeUnmount(() => window.removeEventListener('offline-synced', load))

onMounted(() => {
  load()
  loadEvents()
  initPush()
})
</script>
