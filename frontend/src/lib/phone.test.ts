import { describe, expect, it } from 'vitest'
import { ghanaPhone, phoneHint, typePhone } from './phone'

describe('Ghana phone numbers', () => {
  it('accepts 10 digits starting 02, 03 or 05, and +233', () => {
    expect(ghanaPhone('024 123 4567')).toBe('0241234567')
    expect(ghanaPhone('+233 24 123 4567')).toBe('0241234567')
    expect(ghanaPhone('0205123456')).toBe('0205123456')
  })
  it('refuses wrong numbers', () => {
    for (const bad of ['000000000002124555', '47856125668955', '0000000000', '024123456', '02412345678', '+44 7700 900123']) expect(ghanaPhone(bad)).toBeNull()
  })
  it('stops typing at 10 digits and spaces it', () => {
    expect(typePhone('000000000002124555')).toBe('000 000 0000')
    expect(typePhone('0241234567999')).toBe('024 123 4567')
    expect(typePhone('+233241234567')).toBe('+233 24 123 4567')
  })
  it('says what is wrong while typing', () => {
    expect(phoneHint('0241')).toBe('6 more digits.')
    expect(phoneHint('0000000000')).toBe('Ghana numbers start with 02, 03 or 05.')
    expect(phoneHint('024 123 4567')).toBeNull()
  })
})
