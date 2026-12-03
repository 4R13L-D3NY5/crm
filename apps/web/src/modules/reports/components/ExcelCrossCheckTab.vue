<template>
  <div class="xf-crosscheck-tab">
    <!-- Paso 1 y 2: Carga de Archivo y Mapeo de Columnas -->
    <q-card flat bordered class="xf-panel-card q-pa-md q-mb-md">
      <div class="row items-center justify-between q-col-gutter-sm q-mb-md">
        <div class="col-12 col-md-auto">
          <div class="text-subtitle1 text-bold text-white row items-center q-gutter-x-sm">
            <q-icon name="sym_r_upload_file" size="22px" color="teal-4" />
            <span>Cotejo de Excel / CSV contra Contactos del CRM</span>
          </div>
          <p class="text-caption text-grey-4 q-mt-xs q-mb-none">
            Sube un archivo Excel (.xlsx, .xls) o CSV, indica la columna del celular y verifica al instante quiénes tuvieron contacto real en el CRM (sin importar contactos a la base).
          </p>
        </div>

        <div v-if="rawRows.length > 0" class="col-12 col-md-auto">
          <q-btn
            flat
            dense
            no-caps
            color="grey-4"
            icon="sym_r_restart_alt"
            label="Cargar otro archivo"
            @click="resetAll"
          />
        </div>
      </div>

      <div class="row q-col-gutter-md items-end">
        <div class="col-12 col-md-4">
          <q-file
            v-model="selectedFile"
            dense
            outlined
            dark
            accept=".xlsx,.xls,.csv"
            label="Seleccionar archivo Excel o CSV"
            clearable
            @update:model-value="onFileSelected"
          >
            <template #prepend>
              <q-icon name="sym_r_table_view" color="teal-4" />
            </template>
          </q-file>
        </div>

        <template v-if="sheetNames.length > 0">
          <div v-if="sheetNames.length > 1" class="col-12 col-sm-6 col-md-2">
            <q-select
              v-model="selectedSheet"
              :options="sheetNames"
              dense
              outlined
              dark
              label="Hoja de cálculo"
              @update:model-value="loadSheetData"
            />
          </div>

          <div class="col-12 col-sm-6 col-md-2">
            <q-select
              v-model="headerRowIndex"
              :options="headerRowOptions"
              emit-value
              map-options
              dense
              outlined
              dark
              label="Fila de encabezados"
              @update:model-value="rebuildColumnOptions"
            />
          </div>

          <div class="col-12 col-sm-6 col-md-2">
            <q-select
              v-model="phoneColumn"
              :options="columnOptions"
              emit-value
              map-options
              dense
              outlined
              dark
              label="Columna Celular *"
            />
          </div>

          <div class="col-12 col-sm-6 col-md-2">
            <q-select
              v-model="nameColumn"
              :options="optionalColumnOptions"
              emit-value
              map-options
              dense
              outlined
              dark
              label="Columna Nombre (opcional)"
            />
          </div>

          <div class="col-12 col-sm-6 col-md-2">
            <q-select
              v-model="extraColumn"
              :options="optionalColumnOptions"
              emit-value
              map-options
              dense
              outlined
              dark
              label="Columna Extra / Carrera"
            />
          </div>

          <div class="col-12 col-md-auto row items-center q-gutter-sm">
            <q-btn
              unelevated
              no-caps
              color="primary"
              icon="sym_r_fact_check"
              :label="`Cotejar (${parsedEntries.length} filas)`"
              class="text-bold q-px-md"
              :disable="!phoneColumn || parsedEntries.length === 0"
              :loading="isChecking"
              @click="runCrossCheck"
            />
          </div>
        </template>
      </div>

      <div v-if="sheetNames.length > 0 && !nameColumn" class="text-caption text-amber-4 q-mt-sm row items-center q-gutter-x-xs">
        <q-icon name="sym_r_info" size="16px" />
        <span>Tip: Selecciona también la <b>Columna Nombre</b> para que el reporte muestre los nombres reales de tu Excel y detecte contactos que escribieron desde otro número.</span>
      </div>
    </q-card>

    <!-- Resultados del Cotejo -->
    <template v-if="crossCheckResult">
      <!-- KPIs -->
      <div class="row q-col-gutter-md q-mb-md">
        <div class="col-12 col-sm-6 col-md-3">
          <q-card flat bordered class="xf-kpi-card">
            <div class="xf-kpi-card__title">TOTAL EN LISTA</div>
            <div class="xf-kpi-card__number text-white">{{ crossCheckResult.summary.total }}</div>
            <div class="text-caption text-grey-5 q-mt-xs">Registros procesados</div>
          </q-card>
        </div>

        <div class="col-12 col-sm-6 col-md-3">
          <q-card flat bordered class="xf-kpi-card">
            <div class="xf-kpi-card__title">CON CONTACTO EN CRM</div>
            <div class="xf-kpi-card__number text-positive">
              {{ crossCheckResult.summary.matched }}
              <span class="text-subtitle2 text-teal-3">({{ crossCheckResult.summary.matched_pct }}%)</span>
            </div>
            <div class="text-caption text-grey-5 q-mt-xs">Verificados por celular o nombre</div>
          </q-card>
        </div>

        <div class="col-12 col-sm-6 col-md-3">
          <q-card flat bordered class="xf-kpi-card">
            <div class="xf-kpi-card__title">SIN REGISTRO EN CRM</div>
            <div class="xf-kpi-card__number text-red-4">
              {{ crossCheckResult.summary.unmatched }}
              <span class="text-subtitle2 text-grey-4">({{ crossCheckResult.summary.unmatched_pct }}%)</span>
            </div>
            <div class="text-caption text-grey-5 q-mt-xs">No figuran en la base</div>
          </q-card>
        </div>

        <div class="col-12 col-sm-6 col-md-3">
          <q-card flat bordered class="xf-kpi-card">
            <div class="xf-kpi-card__title">LÍNEAS DETECTADAS</div>
            <div class="q-mt-xs column q-gutter-y-xs">
              <div
                v-for="(count, line) in crossCheckResult.summary.line_breakdown"
                :key="line"
                class="row items-center justify-between text-caption"
              >
                <span class="text-grey-3 ellipsis" style="max-width: 170px">{{ line }}</span>
                <q-badge color="teal-9" text-color="teal-2">{{ count }}</q-badge>
              </div>
              <div v-if="Object.keys(crossCheckResult.summary.line_breakdown).length === 0" class="text-caption text-grey-5">
                Sin conversaciones activas
              </div>
            </div>
          </q-card>
        </div>
      </div>

      <!-- Barra de filtros y exportación -->
      <q-card flat bordered class="xf-panel-card q-pa-md">
        <div class="row items-center justify-between q-col-gutter-sm q-mb-md">
          <div class="col-12 col-md-auto row items-center q-gutter-sm">
            <q-btn-toggle
              v-model="statusFilter"
              dense
              no-caps
              rounded
              toggle-color="primary"
              color="dark"
              text-color="grey-4"
              :options="[
                { label: `Todos (${crossCheckResult.summary.total})`, value: 'all' },
                { label: `Con Contacto (${crossCheckResult.summary.matched})`, value: 'matched' },
                { label: `Sin Registro (${crossCheckResult.summary.unmatched})`, value: 'unmatched' },
              ]"
            />

            <q-input
              v-model="searchText"
              dense
              outlined
              dark
              clearable
              placeholder="Buscar nombre, celular o línea..."
              style="min-width: 240px"
            >
              <template #prepend>
                <q-icon name="sym_r_search" size="18px" />
              </template>
            </q-input>
          </div>

          <div class="col-12 col-md-auto row items-center q-gutter-sm">
            <q-btn
              unelevated
              no-caps
              color="red-9"
              text-color="white"
              icon="sym_r_picture_as_pdf"
              label="Exportar PDF"
              class="text-bold"
              @click="handleExportPdf"
            />
            <q-btn
              unelevated
              no-caps
              color="positive"
              text-color="dark"
              icon="sym_r_download"
              label="Exportar Excel"
              class="text-bold"
              @click="handleExportExcel"
            />
          </div>
        </div>

        <!-- Tabla de resultados -->
        <div class="table-responsive">
          <q-markup-table flat dark dense class="xf-crosscheck-table">
            <thead>
              <tr>
                <th class="text-center">#</th>
                <th class="text-left">Nombre / Referencia</th>
                <th class="text-center">Celular Lista</th>
                <th v-if="extraColumn" class="text-left">Detalle Extra</th>
                <th class="text-center">Estado CRM</th>
                <th class="text-left">Línea / Canal CRM</th>
                <th class="text-center">Msjs (E / S)</th>
                <th class="text-center">Último Msj</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(row, idx) in filteredMergedRows" :key="row.row_index">
                <td class="text-center text-grey-5">{{ idx + 1 }}</td>
                <td class="text-left">
                  <div class="text-weight-medium text-white">
                    {{ row.name || row.crm_contact_name || 'Sin nombre' }}
                  </div>
                  <div v-if="row.match_type === 'name'" class="text-caption text-amber-4">
                    Match por nombre (escribió desde {{ row.crm_phone || 'otro número' }})
                  </div>
                </td>
                <td class="text-center font-mono text-grey-3">{{ row.phone || '-' }}</td>
                <td v-if="extraColumn" class="text-left text-grey-3">{{ row.extra || '-' }}</td>
                <td class="text-center">
                  <q-badge
                    :color="row.matched ? 'positive' : 'negative'"
                    :label="row.matched ? 'Con contacto' : 'Sin registro'"
                  />
                </td>
                <td class="text-left text-grey-2">
                  {{ row.primary_line || '-' }}
                </td>
                <td class="text-center font-mono text-grey-3">
                  {{ row.matched ? `${row.inbound_msgs} / ${row.outbound_msgs}` : '-' }}
                </td>
                <td class="text-center font-mono text-grey-4">
                  {{ row.last_message_at || '-' }}
                </td>
              </tr>
              <tr v-if="filteredMergedRows.length === 0">
                <td :colspan="extraColumn ? 8 : 7" class="text-center q-pa-lg text-grey-5">
                  No hay registros que coincidan con el filtro seleccionado.
                </td>
              </tr>
            </tbody>
          </q-markup-table>
        </div>
      </q-card>
    </template>
  </div>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import * as XLSX from 'xlsx'
import { useAppNotify } from '@/shared/composables/useAppNotify'
import { crossCheckExcelReport } from '../api/reports.api'
import type { ExcelCrossCheckResponse, ExcelCrossCheckResultItem } from '../types/report.types'
import { exportCrossCheckToPdf } from '../utils/exportReportPdf'

const props = defineProps<{
  organizationName: string
}>()

const notify = useAppNotify()

const selectedFile = ref<File | null>(null)
const workbook = ref<XLSX.WorkBook | null>(null)
const sheetNames = ref<string[]>([])
const selectedSheet = ref<string>('')
const rawRows = ref<string[][]>([])

const headerRowIndex = ref<number>(0)
const columnHeaders = ref<string[]>([])
const phoneColumn = ref<string | null>(null)
const nameColumn = ref<string | null>(null)
const extraColumn = ref<string | null>(null)

const isChecking = ref(false)
const crossCheckResult = ref<ExcelCrossCheckResponse | null>(null)
const statusFilter = ref<'all' | 'matched' | 'unmatched'>('all')
const searchText = ref('')

interface ParsedEntry {
  row_index: number
  phone: string
  name: string
  extra: string
}

const headerRowOptions = computed(() => {
  return rawRows.value.slice(0, 15).map((row, idx) => {
    const preview = row.filter(Boolean).slice(0, 3).join(' | ')
    return {
      label: `Fila ${idx + 1}: ${preview || '(vacía)'}`,
      value: idx,
    }
  })
})

const columnOptions = computed(() => {
  return columnHeaders.value.map((header, idx) => ({
    label: header || `Columna ${idx + 1}`,
    value: String(idx),
  }))
})

const optionalColumnOptions = computed(() => [
  { label: '— No usar —', value: '' },
  ...columnOptions.value,
])

const parsedEntries = computed<ParsedEntry[]>(() => {
  if (rawRows.value.length === 0 || phoneColumn.value === null) return []

  const pIdx = Number(phoneColumn.value)
  const nIdx = nameColumn.value ? Number(nameColumn.value) : null
  const eIdx = extraColumn.value ? Number(extraColumn.value) : null

  const entries: ParsedEntry[] = []
  for (let i = headerRowIndex.value + 1; i < rawRows.value.length; i++) {
    const row = rawRows.value[i] || []
    const phone = String(row[pIdx] ?? '').trim()
    const name = nIdx !== null ? String(row[nIdx] ?? '').trim() : ''
    const extra = eIdx !== null ? String(row[eIdx] ?? '').trim() : ''

    if (!phone && !name) continue
    entries.push({
      row_index: entries.length,
      phone,
      name,
      extra,
    })
  }
  return entries
})

const mergedRows = computed(() => {
  if (!crossCheckResult.value) return []
  const byIdx = new Map<number, ExcelCrossCheckResultItem>()
  for (const res of crossCheckResult.value.results) {
    byIdx.set(res.row_index, res)
  }

  return parsedEntries.value.map((entry) => {
    const res = byIdx.get(entry.row_index)
    return {
      ...entry,
      matched: res?.matched ?? false,
      match_type: res?.match_type ?? null,
      crm_contact_name: res?.crm_contact_name ?? null,
      crm_phone: res?.crm_phone ?? null,
      primary_channel: res?.primary_channel ?? null,
      primary_line: res?.primary_line ?? null,
      inbound_msgs: res?.inbound_msgs ?? 0,
      outbound_msgs: res?.outbound_msgs ?? 0,
      last_message_at: res?.last_message_at ?? null,
    }
  })
})

const filteredMergedRows = computed(() => {
  const q = (searchText.value || '').trim().toLowerCase()
  return mergedRows.value.filter((row) => {
    if (statusFilter.value === 'matched' && !row.matched) return false
    if (statusFilter.value === 'unmatched' && row.matched) return false
    if (!q) return true
    return (
      row.name.toLowerCase().includes(q) ||
      row.phone.toLowerCase().includes(q) ||
      (row.extra || '').toLowerCase().includes(q) ||
      (row.primary_line || '').toLowerCase().includes(q) ||
      (row.crm_phone || '').toLowerCase().includes(q)
    )
  })
})

async function onFileSelected(file: File | null) {
  crossCheckResult.value = null
  if (!file) {
    resetAll()
    return
  }

  try {
    const buffer = await file.arrayBuffer()
    const wb = XLSX.read(buffer, { type: 'array' })
    workbook.value = wb
    sheetNames.value = wb.SheetNames
    selectedSheet.value = wb.SheetNames[0] || ''
    loadSheetData()
  } catch {
    notify.error({ message: 'No se pudo leer el archivo Excel/CSV. Verifica el formato.' })
  }
}

function loadSheetData() {
  if (!workbook.value || !selectedSheet.value) return
  const sheet = workbook.value.Sheets[selectedSheet.value]
  if (!sheet) return

  const rows = XLSX.utils.sheet_to_json<string[]>(sheet, {
    header: 1,
    defval: '',
    raw: false,
  })
  rawRows.value = rows.map(r => r.map(cell => String(cell ?? '').trim()))

  // Auto-detectar fila de encabezados buscando palabras clave comunes o >= 3 columnas con texto
  let detectedIdx = 0
  for (let i = 0; i < Math.min(rawRows.value.length, 15); i++) {
    const rowText = rawRows.value[i].join(' ').toLowerCase()
    const nonEmpty = rawRows.value[i].filter(Boolean).length
    if (
      nonEmpty >= 2 &&
      /(celular|telefono|teléfono|phone|whatsapp|nombre|carrera|fecha)/.test(rowText)
    ) {
      detectedIdx = i
      break
    }
  }
  headerRowIndex.value = detectedIdx
  rebuildColumnOptions()
}

function rebuildColumnOptions() {
  const headerRow = rawRows.value[headerRowIndex.value] || []
  columnHeaders.value = headerRow.map((h, i) => h || `Columna ${i + 1}`)

  phoneColumn.value = null
  nameColumn.value = ''
  extraColumn.value = ''

  columnHeaders.value.forEach((h, idx) => {
    const low = h.toLowerCase()
    if (phoneColumn.value === null && /(celular|telefono|teléfono|phone|movil|móvil|whatsapp|fono)/.test(low)) {
      phoneColumn.value = String(idx)
    } else if (!nameColumn.value && /(nombre|estudiante|participante|cliente|completo)/.test(low)) {
      nameColumn.value = String(idx)
    } else if (!extraColumn.value && /(carrera|programa|curso|sede|area|área|categoria|categoría)/.test(low)) {
      extraColumn.value = String(idx)
    }
  })

  if (phoneColumn.value === null && columnHeaders.value.length > 0) {
    phoneColumn.value = '0'
  }
}

async function runCrossCheck() {
  if (parsedEntries.value.length === 0) return

  isChecking.value = true
  try {
    const payload = parsedEntries.value.map(e => ({
      row_index: e.row_index,
      phone: e.phone || null,
      name: e.name || null,
    }))
    crossCheckResult.value = await crossCheckExcelReport(payload)
    statusFilter.value = 'all'
    notify.success({
      message: `Cotejo completado: ${crossCheckResult.value.summary.matched} de ${crossCheckResult.value.summary.total} tuvieron contacto en el CRM.`,
    })
  } catch (err: any) {
    notify.error({
      message: err?.response?.data?.message || 'Error al ejecutar el cotejo contra el CRM.',
    })
  } finally {
    isChecking.value = false
  }
}

function handleExportPdf() {
  if (!crossCheckResult.value) return

  exportCrossCheckToPdf({
    organizationName: props.organizationName,
    sourceFileName: selectedFile.value?.name || 'Lista_Excel',
    summary: crossCheckResult.value.summary,
    rows: mergedRows.value.map((r, i) => ({
      index: i + 1,
      name: r.name || r.crm_contact_name || '',
      phone: r.phone,
      extra: r.extra,
      matched: r.matched,
      matchType: r.match_type,
      crmPhone: r.crm_phone,
      primaryLine: r.primary_line,
      inboundMsgs: r.inbound_msgs,
      outboundMsgs: r.outbound_msgs,
      lastMessageAt: r.last_message_at,
    })),
  })
}

function handleExportExcel() {
  if (!crossCheckResult.value) return

  const exportData = mergedRows.value.map((r, idx) => ({
    '#': idx + 1,
    'Nombre Lista': r.name,
    'Celular Lista': r.phone,
    'Detalle Extra': r.extra,
    'Estado CRM': r.matched ? 'Con contacto' : 'Sin registro',
    'Tipo Coincidencia': r.match_type === 'phone' ? 'Celular' : r.match_type === 'name' ? 'Nombre' : '-',
    'Nombre CRM': r.crm_contact_name || '-',
    'Celular CRM': r.crm_phone || '-',
    'Línea / Canal CRM': r.primary_line || '-',
    'Msjs Entrantes': r.inbound_msgs,
    'Msjs Salientes': r.outbound_msgs,
    'Último Mensaje': r.last_message_at || '-',
  }))

  const ws = XLSX.utils.json_to_sheet(exportData)
  const wb = XLSX.utils.book_new()
  XLSX.utils.book_append_sheet(wb, ws, 'Cotejo CRM')
  const dateStr = new Date().toISOString().split('T')[0]
  XLSX.writeFile(wb, `Cotejo_CRM_${dateStr}.xlsx`)
}

function resetAll() {
  selectedFile.value = null
  workbook.value = null
  sheetNames.value = []
  selectedSheet.value = ''
  rawRows.value = []
  columnHeaders.value = []
  phoneColumn.value = null
  nameColumn.value = null
  extraColumn.value = null
  crossCheckResult.value = null
  searchText.value = ''
}
</script>

<style scoped lang="scss">
.xf-panel-card {
  background: var(--crm-bg-card);
  border: 1px solid var(--crm-color-border);
  border-radius: 14px;
}

.xf-kpi-card {
  background: var(--crm-bg-card);
  border: 1px solid var(--crm-color-border);
  border-radius: 14px;
  padding: 16px;
}

.xf-kpi-card__title {
  font-size: 0.72rem;
  font-weight: 700;
  letter-spacing: 0.06em;
  color: var(--crm-color-muted);
}

.xf-kpi-card__number {
  font-size: 1.75rem;
  font-weight: 800;
  margin-top: 6px;
  line-height: 1.1;
}

.table-responsive {
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
}

.xf-crosscheck-table {
  background: transparent;
}
</style>
