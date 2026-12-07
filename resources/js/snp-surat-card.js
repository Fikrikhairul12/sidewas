const normalize = value => value.trim().replace(/\s+/g, ' ').toLocaleLowerCase('id');

export function snpSuratCard() {
    return {
        butirKeyword: '',

        matchesButir(row) {
            return normalize(row.dataset.snpButirSearch ?? '').includes(normalize(this.butirKeyword));
        },

        get noMatchingButir() {
            return normalize(this.butirKeyword) !== ''
                && ![...this.$root.querySelectorAll('[data-snp-butir-search]')].some(row => this.matchesButir(row));
        },
    };
}
