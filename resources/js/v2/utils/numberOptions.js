// 整数入力の設問をプルダウンにするときの選択肢の最大数。
// 範囲が広すぎる（例: 0〜1000000）と選択肢の生成でブラウザが固まるため、超える場合は数値入力にする
export const MAX_NUMBER_OPTIONS = 100

const toInteger = (value) => {
  if (value === null || value === undefined || value === '') {
    return null
  }
  const number = Number(value)
  return Number.isInteger(number) ? number : null
}

// 最小値・最大値の両方が設定されていて、範囲が狭い場合だけ選択肢の配列を返す。それ以外は空配列
export const numberOptions = (min, max) => {
  const from = toInteger(min)
  const to = toInteger(max)
  if (from === null || to === null || from > to || to - from + 1 > MAX_NUMBER_OPTIONS) {
    return []
  }
  const options = []
  for (let i = from; i <= to; i += 1) {
    options.push(i)
  }
  return options
}
