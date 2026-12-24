import { describe, expect, it } from 'vitest'
import { boxLabel, fromPesewas, linePesewas, splitBoxes, toPesewas } from './pricing'

describe('money in pesewas (no floating-point errors)', () => {
  it('converts both ways exactly', () => {
    expect(toPesewas('1836.50')).toBe(183650)
    expect(toPesewas('5')).toBe(500)
    expect(toPesewas('0.1')).toBe(10)
    expect(toPesewas(null)).toBe(0)
    expect(fromPesewas(183650)).toBe('1836.50')
    expect(fromPesewas(5)).toBe('0.05')
    // 0.1 + 0.2 is exact here, unlike JS floats
    expect(fromPesewas(toPesewas('0.10') + toPesewas('0.20'))).toBe('0.30')
  })
})

describe('box pricing (same rule as the server, App\\Support\\Pricing)', () => {
  it("prices the owner's deodorant example: boxes of 10, GHS 45 a box, GHS 5 a piece", () => {
    expect(linePesewas('5.00', '45.00', 10, 15)).toBe(4500 + 5 * 500) // 1 box + 5 pcs = GHS 70
    expect(linePesewas('5.00', '45.00', 10, 10)).toBe(4500) // exactly one box
    expect(linePesewas('5.00', '45.00', 10, 7)).toBe(3500) // loose pieces only
  })

  it('uses pieces × piece price when there is no box price', () => {
    expect(linePesewas('5.00', null, 10, 15)).toBe(7500)
    expect(linePesewas('85.00', '1836.00', 1, 3)).toBe(25500) // 1 per box = pieces
  })

  it('matches the Nivea sale checked on screen: 1 box + 6 pcs = GHS 2,346', () => {
    expect(fromPesewas(linePesewas('85.00', '1836.00', 24, 30))).toBe('2346.00')
  })

  it('splits and labels quantities', () => {
    expect(splitBoxes(15, 10)).toEqual({ boxes: 1, loose: 5 })
    expect(splitBoxes(4, 0)).toEqual({ boxes: 4, loose: 0 })
    expect(boxLabel(15, 10)).toBe('1 box + 5 pcs')
    expect(boxLabel(30, 10)).toBe('3 boxes')
    expect(boxLabel(1, 10)).toBe('1 pc')
    expect(boxLabel(0, 10)).toBe('0 pcs')
    expect(boxLabel(7, 1)).toBe('7 pcs')
  })
})
