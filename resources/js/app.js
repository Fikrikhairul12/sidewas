import './bootstrap';
import './script';
import './report-navigation';
import './snp-report';
import './navigation-loading';
import './dashboard-chart';
import './statistics-dashboard';
import './produk-hukum';
import './snp-dashboard';

import Alpine from 'alpinejs';
import { produkHukumReport } from './produk-hukum-report';
import { reviuBahanPage } from './reviu-bahan-preview';
import { snpArchiveForm } from './snp-arsip';
import { snpLetterNumber } from './snp-letter-number';
import { snpPerekamanForm } from './snp-perekaman-form';
import { snpSuratCard } from './snp-surat-card';
import { snpSuratList } from './snp-surat-list';
import { registerSnpWorkflow } from './snp-workflow';
import { initializeWorkspaceSidebar } from './workspace-sidebar.js';

window.Alpine = Alpine;
Alpine.data('produkHukumReport', produkHukumReport);
Alpine.data('reviuBahanPage', reviuBahanPage);
Alpine.data('snpArchiveForm', snpArchiveForm);
Alpine.data('snpLetterNumber', snpLetterNumber);
Alpine.data('snpPerekamanForm', snpPerekamanForm);
Alpine.data('snpSuratCard', snpSuratCard);
Alpine.data('snpSuratList', snpSuratList);
registerSnpWorkflow(Alpine);

if (!document.getElementById('kunjungan-app')) initializeWorkspaceSidebar();

const hasEditor = document.querySelector('[data-snp-editor]')
    || [...document.querySelectorAll('template')].some((template) => template.innerHTML.includes('data-snp-editor'));
const editorReady = hasEditor
    ? import('./snp-butir-editor')
    : Promise.resolve();

editorReady.then(() => Alpine.start());
