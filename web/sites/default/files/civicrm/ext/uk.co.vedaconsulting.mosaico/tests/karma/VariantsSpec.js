/* globals describe, beforeEach, it, expect, module, inject */
describe('crmMosaicoVariants', () => {
  let variants;

  beforeEach(module('crmMosaico'));
  beforeEach(inject((crmMosaicoVariants) => {
    variants = crmMosaicoVariants;
  }));

  function newMailing() {
    return {subject: 'Hello', template_options: {}};
  }

  describe('isSplit', () => {
    it('is false without a mailing or without variants', () => {
      expect(variants.isSplit(undefined)).toBe(false);
      expect(variants.isSplit(newMailing())).toBe(false);
    });

    it('is false when every variant is empty', () => {
      const mailing = newMailing();
      mailing.template_options.variants = [{}, {$$hashKey: 'object:1'}];
      expect(variants.isSplit(mailing)).toBe(false);
    });

    it('is true once a field is split, for that field only', () => {
      const mailing = newMailing();
      variants.split(mailing, 'subject', 'Hi');
      expect(variants.isSplit(mailing)).toBe(true);
      expect(variants.isSplit(mailing, 'subject')).toBe(true);
      expect(variants.isSplit(mailing, 'from_name')).toBe(false);
    });

    it('accepts variants keyed by index rather than an array', () => {
      const mailing = newMailing();
      mailing.template_options.variants = {0: {subject: 'A'}, 1: {subject: 'B'}};
      expect(variants.isSplit(mailing)).toBe(true);
    });
  });

  describe('remove', () => {
    it('drops the variants once the last split field is removed', () => {
      const mailing = newMailing();
      variants.split(mailing, 'subject', 'Hi');
      variants.remove(mailing, 'subject', 0);
      expect(mailing.subject).toBe('Hi');
      expect(mailing.template_options.variants).toBeUndefined();
    });

    it('keeps the variants while another field is still split', () => {
      const mailing = newMailing();
      mailing.from_name = 'Sender';
      variants.split(mailing, ['subject', 'from_name']);
      variants.remove(mailing, 'subject', 1);
      expect(mailing.subject).toBe('Hello');
      expect(variants.isSplit(mailing, 'from_name')).toBe(true);
      expect(mailing.template_options.variants.length).toBe(2);
    });
  });
});
