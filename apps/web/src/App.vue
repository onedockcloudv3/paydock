<script setup lang="ts">
import { computed, ref } from 'vue'
import {
  Activity, ArrowDownRight, ArrowUpRight, Bell, ChevronDown, CircleHelp,
  Command, CreditCard, LayoutDashboard, Package, Search, Settings2, ShieldCheck,
  ShoppingBag, Store, Users, Warehouse, Zap
} from 'lucide-vue-next'

const activeNav = ref('Overview')
const search = ref('')
const greeting = computed(() => {
  const hour = new Date().getHours()
  return hour < 12 ? 'Good morning' : hour < 18 ? 'Good afternoon' : 'Good evening'
})

const navigation = [
  { label: 'Overview', icon: LayoutDashboard, section: 'WORKSPACE' },
  { label: 'Point of sale', icon: ShoppingBag, section: 'WORKSPACE' },
  { label: 'Products', icon: Package, section: 'WORKSPACE' },
  { label: 'Inventory', icon: Warehouse, section: 'WORKSPACE' },
  { label: 'Customers', icon: Users, section: 'MANAGE' },
  { label: 'Branches', icon: Store, section: 'MANAGE' },
  { label: 'Payments', icon: CreditCard, section: 'MANAGE' },
  { label: 'Settings', icon: Settings2, section: 'SYSTEM' },
]
const metrics = [
  { label: 'Gross sales', value: '£0.00', note: 'Sales will appear here', icon: ArrowUpRight, trend: 'neutral' },
  { label: 'Orders', value: '0', note: 'No orders recorded yet', icon: ShoppingBag, trend: 'neutral' },
  { label: 'Active products', value: '0', note: 'Your catalogue starts here', icon: Package, trend: 'neutral' },
  { label: 'Customers', value: '0', note: 'Customer records', icon: Users, trend: 'neutral' },
]
</script>

<template>
  <div class="app-shell">
    <aside class="sidebar">
      <div class="brand">
        <img class="brand-logo" src="/paydock-mark.svg" alt="Paydock" />
        <div class="brand-copy"><strong>paydock</strong><span>BY DOS · DIGITAL ORIGIN STUDIOS</span></div>
      </div>
      <button class="business-switch">
        <div class="business-icon"><Store :size="17" /></div>
        <div class="business-copy"><strong>Your business</strong><span>Set up your workspace</span></div>
        <ChevronDown :size="15" class="muted" />
      </button>
      <div v-for="section in ['WORKSPACE', 'MANAGE', 'SYSTEM']" :key="section" class="nav-section">
        <p class="nav-heading">{{ section }}</p>
        <button v-for="item in navigation.filter(n => n.section === section)" :key="item.label"
          class="nav-item" :class="{ active: activeNav === item.label }" @click="activeNav = item.label">
          <component :is="item.icon" :size="18" :stroke-width="1.8" />
          <span>{{ item.label }}</span>
          <span v-if="item.label === 'Point of sale'" class="soon">SOON</span>
        </button>
      </div>
      <div class="sidebar-bottom">
        <div class="secure-note"><ShieldCheck :size="17" /><span>Business workspace<br /><b>Secure foundation</b></span></div>
        <button class="nav-item"><CircleHelp :size="18" /><span>Help & support</span></button>
        <div class="profile"><div class="avatar">DOS</div><div><strong>Workspace owner</strong><span>Administrator</span></div><ChevronDown :size="15" /></div>
      </div>
    </aside>

    <main class="main-area">
      <header class="topbar">
        <div class="breadcrumbs"><span>Workspace</span><span class="slash">/</span><strong>{{ activeNav }}</strong></div>
        <div class="top-actions">
          <label class="search-box"><Search :size="16" /><input v-model="search" placeholder="Search anything..." /><kbd>⌘ K</kbd></label>
          <button class="icon-button" aria-label="Notifications"><Bell :size="18" /><i /></button>
          <div class="top-avatar">D</div>
        </div>
      </header>

      <div class="content">
        <div class="welcome-row">
          <div><div class="eyebrow"><span class="live-dot"></span> YOUR BUSINESS, IN ONE PLACE</div>
            <h1>{{ greeting }}<span class="heading-dot">.</span></h1>
            <p>Your Paydock workspace is ready for its first setup.</p>
          </div>
          <button class="primary-button" @click="activeNav = 'Settings'"><Zap :size="16" /> Complete setup</button>
        </div>

        <div class="setup-banner">
          <div class="setup-icon"><Command :size="21" /></div>
          <div class="setup-text"><strong>Welcome to Paydock</strong><span>Let's get your business ready. Add your business details, create your first branch and invite your team.</span></div>
          <button class="banner-action" @click="activeNav = 'Settings'">Start setup <ArrowUpRight :size="15" /></button>
        </div>

        <div class="section-title"><div><h2>Business overview</h2><p>A snapshot of your workspace activity</p></div><button class="date-filter">Today <ChevronDown :size="14" /></button></div>
        <div class="metric-grid">
          <article v-for="metric in metrics" :key="metric.label" class="metric-card">
            <div class="metric-top"><span>{{ metric.label }}</span><div class="metric-icon"><component :is="metric.icon" :size="17" /></div></div>
            <strong class="metric-value">{{ metric.value }}</strong><span class="metric-note">{{ metric.note }}</span>
          </article>
        </div>

        <div class="lower-grid">
          <section class="panel activity-panel"><div class="panel-heading"><div><h3>Activity</h3><p>Your latest business activity</p></div><button class="quiet-button">View all <ArrowUpRight :size="14" /></button></div>
            <div class="empty-state"><div class="empty-icon"><Activity :size="22" /></div><strong>No activity yet</strong><span>Once your business starts trading, activity will appear here.</span></div>
          </section>
          <section class="panel checklist-panel"><div class="panel-heading"><div><h3>Getting started</h3><p>Your setup checklist</p></div><span class="progress-label">0 of 4</span></div>
            <div class="progress-track"><span /></div>
            <div class="check-row"><span class="check-circle">1</span><div><strong>Add business details</strong><span>Business name, address and currency</span></div><ArrowDownRight :size="16" /></div>
            <div class="check-row"><span class="check-circle">2</span><div><strong>Create your first branch</strong><span>Set up your first trading location</span></div><ArrowDownRight :size="16" /></div>
            <div class="check-row"><span class="check-circle">3</span><div><strong>Invite your team</strong><span>Add staff and assign permissions</span></div><ArrowDownRight :size="16" /></div>
            <div class="check-row"><span class="check-circle">4</span><div><strong>Configure preferences</strong><span>Tax, receipts and regional settings</span></div><ArrowDownRight :size="16" /></div>
          </section>
        </div>
        <footer class="footer"><span>© {{ new Date().getFullYear() }} Paydock by DOS — Digital Origin Studios</span><span>Phase 1 · Foundation preview</span></footer>
      </div>
    </main>
  </div>
</template>
