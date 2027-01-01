<script setup>
import { ref, watch, onBeforeUnmount } from 'vue'
import { getAnalyses, analyzeAttachment, markReviewed } from '@/api/documentAnalysis'

const props = defineProps({ requestId: { type: [Number, String], required: true } })

const files = ref([])
const loading = ref(true)
const error = ref('')
let timer

const severity = {
  high: { color: 'error', icon: 'mdi-alert-octagon-outline' },
  medium: { color: 'warning', icon: 'mdi-alert-outline' },
  low: { color: 'info', icon: 'mdi-information-outline' },
}
const readability = { clear: 'success', partial: 'warning', unreadable: 'error' }

const busy = (f) => ['queued', 'processing'].includes(f.analysis?.status)
const fileIcon = (name = '') =>
  name.toLowerCase().endsWith('.pdf') ? 'mdi-file-pdf-box' : 'mdi-file-image-outline'

async function load() {
  clearTimeout(timer)
  const id = props.requestId
  try {
    const data = await getAnalyses(id)
    if (id !== props.requestId) return
    files.value = data
    error.value = ''
    if (data.some(busy)) timer = setTimeout(load, 3000)
  } catch {
    error.value = 'Could not load the analysis. Close this and try again.'
  } finally {
    if (id === props.requestId) loading.value = false
  }
}

async function run(action) {
  try {
    await action()
    await load()
  } catch (e) {
    error.value = e.response?.data?.message || 'That did not work. Try again.'
  }
}

watch(
  () => props.requestId,
  () => {
    files.value = []
    loading.value = true
    load()
  },
  { immediate: true },
)
onBeforeUnmount(() => clearTimeout(timer))
</script>

<template>
  <div class="panel">
    <header class="panel-head">
      <div class="head-icon">
        <v-icon icon="mdi-text-box-search-outline" size="22" />
      </div>
      <div>
        <h3>AI document check</h3>
        <p>Suggestions only. Compare with the original file before acting.</p>
      </div>
    </header>

    <div class="panel-body">
      <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-3">
        {{ error }}
      </v-alert>

      <v-skeleton-loader v-if="loading" type="list-item-avatar-two-line" />

      <div v-else-if="!files.length && !error" class="empty">
        <v-icon icon="mdi-paperclip-off" size="32" />
        <p>No files attached to this request.</p>
      </div>

      <article v-for="f in files" :key="f.id" class="file">
        <div class="file-head">
          <v-icon :icon="fileIcon(f.name)" size="28" color="#0f1e3d" />
          <div class="file-name">
            <strong :title="f.name">{{ f.name }}</strong>
            <span v-if="busy(f)">Analyzing…</span>
            <span v-else-if="f.analysis?.status === 'done'">
              {{ f.analysis.result.document_type }}
            </span>
            <span v-else>Not analyzed yet</span>
          </div>
          <v-btn
            size="small"
            rounded="pill"
            :variant="f.analysis ? 'tonal' : 'flat'"
            color="#0f1e3d"
            class="text-none"
            :loading="busy(f)"
            @click="run(() => analyzeAttachment(requestId, f.id))"
          >
            {{ f.analysis ? 'Analyze again' : 'Analyze' }}
          </v-btn>
        </div>

        <v-progress-linear v-if="busy(f)" indeterminate color="#f5a623" height="3" />

        <v-alert
          v-if="f.analysis?.status === 'failed'"
          type="error"
          variant="tonal"
          density="compact"
          class="ma-3"
        >
          {{ f.analysis.error }}
        </v-alert>

        <div v-if="f.analysis?.status === 'done'" class="result">
          <div class="d-flex flex-wrap align-center ga-2">
            <v-chip size="small" variant="tonal" :color="readability[f.analysis.result.readability]">
              Readability: {{ f.analysis.result.readability }}
            </v-chip>
            <v-chip
              v-for="c in f.analysis.result.suggested_categories"
              :key="c"
              size="small"
              variant="tonal"
              color="#8a6516"
              prepend-icon="mdi-tag-outline"
            >
              Suggested: {{ c }}
            </v-chip>
          </div>

          <section v-if="f.analysis.result.flags.length">
            <h4>Check these ({{ f.analysis.result.flags.length }})</h4>
            <v-alert
              v-for="(flag, i) in f.analysis.result.flags"
              :key="i"
              :color="severity[flag.severity].color"
              :icon="severity[flag.severity].icon"
              variant="tonal"
              density="compact"
              class="mb-2"
            >
              {{ flag.message }}
            </v-alert>
          </section>

          <section v-if="f.analysis.result.missing.length">
            <h4>Missing or unreadable</h4>
            <ul class="missing">
              <li v-for="m in f.analysis.result.missing" :key="m">
                <v-icon icon="mdi-close-circle-outline" size="16" color="error" />
                {{ m }}
              </li>
            </ul>
          </section>

          <section v-if="f.analysis.result.fields.length">
            <h4>Extracted details</h4>
            <dl class="fields">
              <div v-for="(field, i) in f.analysis.result.fields" :key="i">
                <dt>{{ field.label }}</dt>
                <dd>{{ field.value || '—' }}</dd>
              </div>
            </dl>
          </section>

          <footer class="d-flex justify-end">
            <v-chip
              v-if="f.analysis.reviewed_at"
              color="success"
              variant="tonal"
              prepend-icon="mdi-check-circle-outline"
            >
              Reviewed by staff
            </v-chip>
            <v-btn
              v-else
              size="small"
              rounded="pill"
              color="#f5a623"
              variant="flat"
              class="text-none"
              prepend-icon="mdi-check"
              @click="run(() => markReviewed(f.analysis.id))"
            >
              Mark as reviewed
            </v-btn>
          </footer>
        </div>
      </article>
    </div>
  </div>
</template>

<style scoped>
.panel { background: #fff; border-radius: 16px; overflow: hidden; }
.panel-head { display: flex; gap: 12px; align-items: center; padding: 18px 20px; background: #0f1e3d; color: #fff; }
.head-icon { display: grid; place-items: center; width: 40px; height: 40px; border-radius: 10px; background: #f5a623; flex-shrink: 0; }
.panel-head h3 { font-size: 15px; font-weight: 600; }
.panel-head p { font-size: 12px; opacity: 0.7; }
.panel-body { padding: 16px; }
.empty { text-align: center; color: #888; padding: 32px 0; font-size: 13px; }
.file { border: 1px solid #e8e3d8; border-radius: 12px; overflow: hidden; margin-bottom: 12px; }
.file-head { display: flex; align-items: center; gap: 12px; padding: 12px 14px; }
.file-name { flex: 1; min-width: 0; display: flex; flex-direction: column; }
.file-name strong { font-size: 13px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.file-name span { font-size: 12px; color: #777; }
.result { display: flex; flex-direction: column; gap: 16px; padding: 14px; background: #faf9f6; border-top: 1px solid #e8e3d8; font-size: 13px; }
h4 { font-size: 13px; font-weight: 600; color: #0f1e3d; margin-bottom: 8px; }
.missing { list-style: none; padding: 0; }
.missing li { display: flex; gap: 8px; align-items: flex-start; margin-bottom: 4px; }
.fields { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 8px; }
.fields div { background: #fff; border: 1px solid #eee9de; border-radius: 8px; padding: 8px 10px; }
.fields dt { font-size: 11px; color: #777; }
.fields dd { font-weight: 500; overflow-wrap: anywhere; }
</style>