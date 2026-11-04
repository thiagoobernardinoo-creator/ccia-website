'use strict';
/* Interpretador aritmético determinístico. NUNCA executa código do usuário via eval/Function. */
(() => {
  class FormulaError extends Error {}
  const canon = name => String(name).toUpperCase();
  function lex(source) {
    const tokens = [];
    let i = 0;
    while (i < source.length) {
      const rest = source.slice(i);
      if (/^\s/.test(rest)) {i++; continue;}
      let match = /^(?:\d+(?:[.,]\d+)?|[.,]\d+)/.exec(rest);
      if (match) {
        const value = Number(match[0].replace(',', '.'));
        if (!Number.isFinite(value)) throw new FormulaError('Número inválido na fórmula.');
        tokens.push({type:'number', value}); i += match[0].length; continue;
      }
      match = /^[A-Za-z][A-Za-z0-9_]*/.exec(rest);
      if (match) {tokens.push({type:'id', value:canon(match[0])}); i += match[0].length; continue;}
      if ('+-*/()'.includes(source[i])) {tokens.push({type:source[i], value:source[i]}); i++; continue;}
      throw new FormulaError(`Símbolo não aceito: ${source[i]}`);
    }
    if (tokens.length > 180) throw new FormulaError('Expressão muito longa.');
    return tokens;
  }
  function expression(input) {
    const ts = lex(input);
    let pos = 0, depth = 0;
    const peek = () => ts[pos];
    const consume = type => {if (peek()?.type === type) {pos++; return true;} return false;};
    function atom() {
      if (++depth > 34) throw new FormulaError('Parênteses em excesso.');
      let value;
      if (consume('+')) value = atom();
      else if (consume('-')) value = {type:'unary', value:atom()};
      else if (consume('(')) {
        value = add();
        if (!consume(')')) throw new FormulaError('Confira os parênteses da fórmula.');
      } else if (peek()?.type === 'number') value = {type:'number', value:ts[pos++].value};
      else if (peek()?.type === 'id') value = {type:'id', value:ts[pos++].value};
      else throw new FormulaError('Expressão incompleta. Confira números e operadores.');
      depth--;
      return value;
    }
    function product() {
      let lhs = atom();
      while (peek()) {
        let op;
        if (consume('*')) op = '*';
        else if (consume('/')) op = '/';
        else if (peek()?.type === 'id') op = '*'; // Ex.: 0.4FF = 0.4 * FF
        else if (peek()?.type === '(') {
          if (ts[pos-1]?.type === 'id') throw new FormulaError('Funções como ABS() não são suportadas. Use apenas operações aritméticas.');
          op = '*';
        }
        else break;
        lhs = {type:'bin', op, lhs, rhs:atom()};
      }
      return lhs;
    }
    function add() {
      let lhs = product();
      while (peek()?.type === '+' || peek()?.type === '-') {
        const op = ts[pos++].type;
        lhs = {type:'bin', op, lhs, rhs:product()};
      }
      return lhs;
    }
    if (!ts.length) throw new FormulaError('Informe a expressão.');
    const result = add();
    if (pos !== ts.length) throw new FormulaError('Há símbolos extras ou um operador faltando na fórmula.');
    return result;
  }
  function collectNames(node, into) {
    if (node.type === 'id') into.add(node.value);
    if (node.type === 'bin') {collectNames(node.lhs, into); collectNames(node.rhs, into);}
    if (node.type === 'unary') collectNames(node.value, into);
  }
  function compile(source) {
    const content = String(source || '').trim();
    if (!content || content.length > 2400) throw new FormulaError('Informe uma fórmula com até 2400 caracteres.');
    const lines = content.split(/[;\n]+/).map(line => line.trim()).filter(Boolean);
    if (!lines.length || lines.length > 18) throw new FormulaError('A fórmula aceita de 1 a 18 linhas.');
    const definitions = new Map();
    const mentioned = new Set();
    let finalName = '';
    for (const line of lines) {
      const main = /^([A-Za-z][A-Za-z0-9_]*)\s*=\s*(.+)$/i.exec(line);
      if (!main || main[1].length > 20) throw new FormulaError(`Use "NOME = expressão" em cada linha: ${line.slice(0, 35)}`);
      const variable = canon(main[1]);
      const parts = main[2].split(/\s+se\s+/i);
      if (parts.length > 2) throw new FormulaError('Use no máximo uma condição "se" por linha.');
      const ast = expression(parts[0]);
      collectNames(ast, mentioned);
      let condition = null;
      if (parts.length === 2) {
        const conditionMatch = /^(.+?)\s*(>=|<=|==|=|>|<)\s*(.+)$/.exec(parts[1]);
        if (!conditionMatch) throw new FormulaError('A condição deve ter formato "se P >= 5,5".');
        condition = {lhs:expression(conditionMatch[1]), op:conditionMatch[2], rhs:expression(conditionMatch[3])};
        collectNames(condition.lhs, mentioned); collectNames(condition.rhs, mentioned);
      }
      if (!definitions.has(variable)) definitions.set(variable, []);
      if (definitions.get(variable).some(rule => !rule.condition && !condition)) throw new FormulaError(`A variável ${variable} tem duas fórmulas sem condição.`);
      definitions.get(variable).push({ast, condition});
      finalName = variable;
    }
    const names = [...mentioned].filter(name => !definitions.has(name));
    if (names.length > 30) throw new FormulaError('São permitidas até 30 notas diferentes.');
    if (!names.length) throw new FormulaError('Inclua pelo menos uma nota (P1, P2, T1 etc.).');
    const final = ['NF', 'MF', 'MEDIA_FINAL', 'MEDIA'].find(name => definitions.has(name)) || finalName;
    const rules = {definitions, variables:names, final, source:content};
    // Verifica dependências circulares mesmo com notas pendentes.
    function links(node, result) {collectNames(node,result);}
    const visited = new Set(), visiting = new Set();
    function check(name) {
      if (visited.has(name)) return;
      if (visiting.has(name)) throw new FormulaError(`Dependência circular envolvendo ${name}.`);
      visiting.add(name);
      for (const rule of definitions.get(name) || []) {
        const next = new Set(); links(rule.ast,next);
        if (rule.condition) {links(rule.condition.lhs,next);links(rule.condition.rhs,next);}
        [...next].filter(dep => definitions.has(dep)).forEach(check);
      }
      visiting.delete(name); visited.add(name);
    }
    [...definitions.keys()].forEach(check);
    return rules;
  }
  function evaluate(compiled, grades) {
    const memo = new Map(), active = new Set();
    const value = node => {
      if (node.type === 'number') return node.value;
      if (node.type === 'id') return resolve(node.value);
      if (node.type === 'unary') {const n=value(node.value); return n === null ? null : -n;}
      const l = value(node.lhs), r = value(node.rhs);
      if (l === null || r === null) return null;
      let val;
      if (node.op === '+') val = l + r;
      if (node.op === '-') val = l - r;
      if (node.op === '*') val = l * r;
      if (node.op === '/') {
        if (Math.abs(r) < 1e-12) throw new FormulaError('Divisão por zero na fórmula.');
        val = l / r;
      }
      if (!Number.isFinite(val)) throw new FormulaError('Resultado numérico inválido.');
      return val;
    };
    function matches(condition) {
      if (!condition) return true;
      const left = value(condition.lhs), right = value(condition.rhs);
      if (left === null || right === null) return null;
      if (condition.op === '>=') return left >= right - 1e-10;
      if (condition.op === '<=') return left <= right + 1e-10;
      if (condition.op === '>') return left > right + 1e-10;
      if (condition.op === '<') return left < right - 1e-10;
      return Math.abs(left - right) < 1e-10;
    }
    function resolve(name) {
      if (!compiled.definitions.has(name)) {
        const val = grades[name];
        return val === null || val === undefined || val === '' ? null : Number(val);
      }
      if (memo.has(name)) return memo.get(name);
      if (active.has(name)) throw new FormulaError('Fórmula circular.');
      active.add(name);
      const rules = compiled.definitions.get(name);
      const trueRules = [], fallback = rules.filter(rule => !rule.condition);
      let unknownCondition = false;
      for (const rule of rules.filter(rule => rule.condition)) {
        const valid = matches(rule.condition);
        if (valid === true) trueRules.push(rule);
        if (valid === null) unknownCondition = true;
      }
      if (trueRules.length > 1) throw new FormulaError(`Condições sobrepostas para ${name}.`);
      let result = null;
      if (trueRules.length === 1) result = value(trueRules[0].ast);
      else if (!unknownCondition && fallback.length === 1) result = value(fallback[0].ast);
      else if (!unknownCondition && !fallback.length) result = null;
      active.delete(name);
      memo.set(name, result);
      return result;
    }
    return resolve(compiled.final);
  }
  function required(compiled, grades, threshold) {
    const missing = compiled.variables.filter(name => grades[name] === null || grades[name] === undefined || grades[name] === '');
    if (!missing.length) return null;
    let found = null, hasGap = false, satisfiedAfter = false;
    // Simulação exaustiva por centésimo, sem pressupor linearidade nem derivar coeficientes.
    for (let n=0; n<=1000; n++) {
      const hypothetical = {...grades};
      missing.forEach(name => {hypothetical[name] = n/100;});
      let result;
      try {result = evaluate(compiled, hypothetical);} catch {return {error:true};}
      if (result === null) {hasGap = true; continue;}
      const reached = result >= threshold - 1e-8;
      if (reached) {
        if (found === null) found = n/100;
        satisfiedAfter = true;
      } else if (satisfiedAfter) hasGap = true;
    }
    return {note: found, hasGap};
  }
  window.CCIA_FORMULA = {compile, evaluate, required, FormulaError};
})();
