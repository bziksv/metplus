;(function() {
	'use strict';

	function formatQtyNumber(value, decimals)
	{
		if (value === null || value === '' || isNaN(value))
		{
			return '';
		}

		var formatted = parseFloat(value).toFixed(decimals);
		return formatted.replace(/\.?0+$/, '');
	}

	function parseInputNumber(raw)
	{
		var num = parseFloat(String(raw || '').replace(/\s/g, '').replace(',', '.'));
		return isNaN(num) ? null : num;
	}

	function getPiecesStep(itemData)
	{
		if (isHalfPiecesItem(itemData)) {
			return 0.5;
		}

		if (isBasicSheetWidthMeterItem(itemData)) {
			var steps = getBasicSheetWidthSteps(itemData);
			return steps ? steps.piecesStep : 1;
		}

		if (isWholeSheetItem(itemData) || isOnlyPiecesItem(itemData)) {
			return 1;
		}

		return 1;
	}

	function isBasicSheetWidthMeterItem(itemData)
	{
		return !!(
			itemData
			&& itemData.BASIC_SHEET
			&& parseFloat(itemData.BASKET_WIDTH) > 0
			&& parseFloat(itemData.BASKET_LENGTH_PER_PIECE) > 0
		);
	}

	function getBasicSheetWidthSteps(itemData)
	{
		var length = parseFloat(itemData.BASKET_LENGTH_PER_PIECE) || 0;
		var width = parseFloat(itemData.BASKET_WIDTH) || 0;
		if (length <= 0 || width <= 0) {
			return null;
		}

		// Шаг — 1 м по длине листа (Длина_Расчет)
		var lengthMeters = Math.max(1, Math.round(length));
		var piecesStep = 1 / lengthMeters;

		return {
			lengthMeters: lengthMeters,
			widthMeters: lengthMeters,
			piecesStep: piecesStep,
			areaStep: width,
			metersStep: 1,
			minPieces: piecesStep,
			minArea: width,
			minMeters: 1
		};
	}

	function isWholeSheetItem(itemData)
	{
		if (!itemData) {
			return false;
		}

		if (itemData.BASIC_SHEET) {
			return false;
		}

		if (itemData.WHOLE_SHEET_PIECES) {
			return true;
		}

		return !!itemData.IS_SHEET && !itemData.HALF_PIECES;
	}

	function enrichItemDataFromRow(itemData, target)
	{
		if (!itemData || !target) {
			return itemData;
		}

		var row = BX.findParent(target, {attrs: {'data-entity': 'basket-item'}});
		if (!row) {
			return itemData;
		}

		var merged = BX.clone(itemData);
		if (String(row.getAttribute('data-only-pieces') || '0') === '1') {
			merged.ONLY_PIECES = true;
		} else {
			merged.ONLY_PIECES = false;
		}
		if (String(row.getAttribute('data-no-length') || '0') === '1') {
			merged.NO_LENGTH_PRODUCT = true;
		} else {
			merged.NO_LENGTH_PRODUCT = false;
		}
		if (String(row.getAttribute('data-half-pieces') || '0') === '1') {
			merged.HALF_PIECES = true;
		} else {
			merged.HALF_PIECES = false;
		}
		if (String(row.getAttribute('data-free-cutting') || '0') === '1') {
			merged.FREE_CUTTING_1M = true;
		} else {
			merged.FREE_CUTTING_1M = false;
		}
		if (String(row.getAttribute('data-whole-piece-meters') || '0') === '1') {
			merged.WHOLE_PIECE_METERS = true;
		} else {
			merged.WHOLE_PIECE_METERS = false;
		}
		if (String(row.getAttribute('data-bulk-weight-sale') || '0') === '1') {
			merged.BULK_WEIGHT_SALE = true;
		} else {
			merged.BULK_WEIGHT_SALE = false;
		}
		var minBulkWeight = parseFloat(row.getAttribute('data-min-bulk-weight') || '0');
		if (minBulkWeight > 0) {
			merged.MIN_BULK_WEIGHT = minBulkWeight;
		}
		var weightPerMeterAttr = parseFloat(row.getAttribute('data-weight-per-meter') || '0');
		if (weightPerMeterAttr > 0) {
			merged.BASKET_WEIGHT_PER_METER = weightPerMeterAttr;
		}
		if (String(row.getAttribute('data-basic-sheet') || '0') === '1') {
			merged.BASIC_SHEET = true;
		} else {
			merged.BASIC_SHEET = false;
		}
		if (String(row.getAttribute('data-whole-sheet-pieces') || '0') === '1') {
			merged.WHOLE_SHEET_PIECES = true;
		} else {
			merged.WHOLE_SHEET_PIECES = false;
		}
		if (String(row.getAttribute('data-is-sheet') || '0') === '1') {
			merged.IS_SHEET = true;
		}

		var lengthPerPiece = parseFloat(row.getAttribute('data-length-per-piece') || '0');
		if (lengthPerPiece > 0) {
			merged.BASKET_LENGTH_PER_PIECE = lengthPerPiece;
		}

		var width = parseFloat(row.getAttribute('data-basket-width') || row.getAttribute('data-cutting-stock') || '0');
		if (width > 0) {
			merged.BASKET_WIDTH = width;
		}

		return merged;
	}

	function isFreeMeterCuttingItem(itemData)
	{
		return !!(itemData && itemData.FREE_CUTTING_1M && !itemData.IS_SHEET);
	}

	function isOnlyPiecesItem(itemData)
	{
		return !!(itemData && itemData.ONLY_PIECES);
	}

	function isNoLengthItem(itemData)
	{
		// Моток и т.п.: нет Длина_Расчет — QUANTITY = штуки, м/м² не используется
		return !!(itemData && itemData.NO_LENGTH_PRODUCT);
	}

	function isHalfPiecesItem(itemData)
	{
		// «Только шт и 0,5 шт» — шаг 0.5 шт (в т.ч. листы с этим свойством)
		return !!(itemData && itemData.HALF_PIECES && !isOnlyPiecesItem(itemData));
	}

	function isWholePieceMetersItem(itemData)
	{
		return !!(itemData && itemData.WHOLE_PIECE_METERS && !isOnlyPiecesItem(itemData) && !isHalfPiecesItem(itemData));
	}

	function isBulkWeightOrderQty(itemData, metersQty)
	{
		if (!itemData || !itemData.BULK_WEIGHT_SALE) {
			return false;
		}

		var weightPerMeter = parseFloat(itemData.BASKET_WEIGHT_PER_METER) || 0;
		var minBulk = parseFloat(itemData.MIN_BULK_WEIGHT) || 0;
		metersQty = parseFloat(metersQty);
		if (weightPerMeter <= 0 || minBulk <= 0 || isNaN(metersQty) || metersQty <= 0) {
			return false;
		}

		return (metersQty * weightPerMeter) + 0.0001 >= minBulk;
	}

	function enrichItemDataById(itemData)
	{
		if (!itemData) {
			return itemData;
		}

		var row = document.getElementById('basket-item-' + itemData.ID);
		if (!row) {
			return itemData;
		}

		return enrichItemDataFromRow(itemData, row);
	}

	function snapHalfPiecesUp(pieces)
	{
		pieces = parseFloat(pieces);
		if (isNaN(pieces) || pieces < 0.5) {
			return 0.5;
		}
		var steps = pieces * 2;
		var nearest = Math.round(steps);
		if (Math.abs(steps - nearest) < 1e-6) {
			return Math.max(0.5, nearest / 2);
		}
		return Math.max(0.5, Math.ceil(steps) / 2);
	}

	function snapPiecesValue(pieces, itemData)
	{
		if (isHalfPiecesItem(itemData)) {
			return snapHalfPiecesUp(pieces);
		}

		if (isBasicSheetWidthMeterItem(itemData)) {
			var steps = getBasicSheetWidthSteps(itemData);
			if (!steps) {
				return pieces;
			}

			var widthUnits = Math.max(1, Math.round(pieces / steps.piecesStep));
			return parseFloat((widthUnits * steps.piecesStep).toFixed(6));
		}

		if (isOnlyPiecesItem(itemData)) {
			pieces = parseFloat(pieces);
			if (isNaN(pieces) || pieces <= 0) {
				return 1;
			}
			if (Math.abs(pieces - Math.round(pieces)) < 1e-6) {
				return Math.max(1, Math.round(pieces));
			}
			return Math.max(1, Math.ceil(pieces));
		}

		if (isWholePieceMetersItem(itemData)) {
			pieces = parseFloat(pieces);
			if (isNaN(pieces) || pieces <= 0) {
				return 1;
			}
			var lengthPerPiece = parseFloat(itemData.BASKET_LENGTH_PER_PIECE) || 0;
			if (lengthPerPiece > 0 && isBulkWeightOrderQty(itemData, pieces * lengthPerPiece)) {
				return pieces;
			}
			return Math.max(1, Math.round(pieces));
		}

		if (pieces < 1) {
			return 1;
		}

		return Math.round(pieces);
	}

	function formatPiecesDisplay(pieces, itemData)
	{
		if (isHalfPiecesItem(itemData)) {
			var half = snapPiecesValue(pieces, itemData);
			return Math.abs(half - Math.round(half)) < 0.01
				? String(Math.round(half))
				: formatQtyNumber(half, 1);
		}

		if (isBasicSheetWidthMeterItem(itemData)) {
			return formatQtyNumber(snapPiecesValue(pieces, itemData), 3);
		}

		if (isWholeSheetItem(itemData) || isOnlyPiecesItem(itemData)) {
			return String(Math.max(1, Math.round(pieces)));
		}

		if (isWholePieceMetersItem(itemData)) {
			return Math.abs(pieces - Math.round(pieces)) < 0.01
				? String(Math.round(pieces))
				: formatQtyNumber(pieces, 3);
		}

		if (isFreeMeterCuttingItem(itemData)) {
			return Math.abs(pieces - Math.round(pieces)) < 0.01
				? String(Math.round(pieces))
				: formatQtyNumber(pieces, 2);
		}

		return Math.abs(pieces - Math.round(pieces)) < 0.01
			? String(Math.round(pieces))
			: formatQtyNumber(pieces, 2);
	}

	function isPipeMeterStepItem(itemData)
	{
		// прутки/трубы: метры только целыми
		// (кроме «ТОЛЬКО ШТ» и «0,5 шт» — там шаг = длина / пол-длины штуки)
		return !!(
			itemData
			&& !itemData.IS_SHEET
			&& !isWholeSheetItem(itemData)
			&& !isOnlyPiecesItem(itemData)
			&& !isHalfPiecesItem(itemData)
			&& !isWholePieceMetersItem(itemData)
		);
	}

	function snapMetersForItem(metersQty, itemData)
	{
		var lengthPerPiece = parseFloat(itemData.BASKET_LENGTH_PER_PIECE) || 0;
		metersQty = parseFloat(metersQty);
		if (isNaN(metersQty) || metersQty < 0)
		{
			return metersQty;
		}

		if (isHalfPiecesItem(itemData) && lengthPerPiece > 0)
		{
			var halfPieces = snapHalfPiecesUp(metersQty / lengthPerPiece);
			return parseFloat((halfPieces * lengthPerPiece).toFixed(5));
		}

		if (isBasicSheetWidthMeterItem(itemData) && lengthPerPiece > 0)
		{
			var basicSteps = getBasicSheetWidthSteps(itemData);
			var widthUnits = Math.max(1, Math.round(metersQty / basicSteps.metersStep));
			return parseFloat((widthUnits * basicSteps.metersStep).toFixed(5));
		}

		if (isWholeSheetItem(itemData) && lengthPerPiece > 0)
		{
			var wholePieces = Math.max(1, Math.round(metersQty / lengthPerPiece));
			return parseFloat((wholePieces * lengthPerPiece).toFixed(5));
		}

		if (isOnlyPiecesItem(itemData) && lengthPerPiece > 0)
		{
			var rawPieces = metersQty / lengthPerPiece;
			var onlyPieces = Math.abs(rawPieces - Math.round(rawPieces)) < 1e-6
				? Math.max(1, Math.round(rawPieces))
				: Math.max(1, Math.ceil(rawPieces));
			return parseFloat((onlyPieces * lengthPerPiece).toFixed(5));
		}

		if (isWholePieceMetersItem(itemData) && lengthPerPiece > 0)
		{
			if (isBulkWeightOrderQty(itemData, metersQty))
			{
				return parseFloat(metersQty.toFixed(5));
			}
			var wholePieces = Math.max(1, Math.round(metersQty / lengthPerPiece));
			return parseFloat((wholePieces * lengthPerPiece).toFixed(5));
		}

		if (isFreeMeterCuttingItem(itemData))
		{
			return Math.max(1, Math.round(metersQty));
		}

		if (isPipeMeterStepItem(itemData))
		{
			return Math.max(0.1, Math.round(metersQty * 10) / 10);
		}

		return metersQty;
	}

	function calcBasketQtyDisplay(itemData, metersQty)
	{
		var meters = parseFloat(metersQty) || 0;
		var lengthPerPiece = parseFloat(itemData.BASKET_LENGTH_PER_PIECE) || 0;
		var weightPerMeter = parseFloat(itemData.BASKET_WEIGHT_PER_METER) || 0;
		var width = parseFloat(itemData.BASKET_WIDTH) || 0;

		// Без длины: QUANTITY = штуки, колонка м/м² пустая («не используется» в разметке)
		if (isNoLengthItem(itemData) || (lengthPerPiece <= 0 && width <= 0))
		{
			var pieceCount = Math.max(1, Math.round(meters));
			var pieceWeight = weightPerMeter > 0 ? pieceCount * weightPerMeter : null;

			return {
				pieces: formatPiecesDisplay(pieceCount, itemData),
				area: '',
				areaUnit: '',
				weight: pieceWeight !== null ? formatQtyNumber(pieceWeight, 3) : ''
			};
		}

		var pieces = lengthPerPiece > 0 ? meters / lengthPerPiece : null;
		var weight = weightPerMeter > 0 ? meters * weightPerMeter : null;
		var areaValue;
		var areaUnit;

		if (width > 0)
		{
			areaValue = meters * width;
			areaUnit = 'м²';
		}
		else
		{
			areaValue = meters;
			areaUnit = 'м';
		}

		var piecesStr = '';
		if (pieces !== null)
		{
			piecesStr = formatPiecesDisplay(pieces, itemData);
		}

		return {
			pieces: piecesStr,
			area: formatQtyNumber(areaValue, width > 0 ? 3 : 2),
			areaUnit: areaUnit,
			weight: weight !== null ? formatQtyNumber(weight, 3) : ''
		};
	}

	function setNodeValue(node, value)
	{
		if (!node)
		{
			return;
		}

		if (document.activeElement === node)
		{
			return;
		}

		if (node.tagName === 'INPUT')
		{
			node.value = value;
		}
		else
		{
			node.textContent = value;
		}
	}

	function updateBasketQtyDisplay(itemData, metersQty)
	{
		var display = calcBasketQtyDisplay(itemData, metersQty);
		var piecesNode = document.querySelector('[data-entity="basket-item-pieces-' + itemData.ID + '"]');
		var areaNode = document.querySelector('[data-entity="basket-item-area-' + itemData.ID + '"]');
		var weightNode = document.querySelector('[data-entity="basket-item-weight-' + itemData.ID + '"]');
		var unitNode = document.querySelector('[data-entity="basket-item-area-unit-' + itemData.ID + '"]');

		setNodeValue(piecesNode, display.pieces);
		setNodeValue(areaNode, display.area);
		setNodeValue(weightNode, display.weight);
		syncDisplayPiecesAttr(itemData, display.pieces);

		if (unitNode)
		{
			unitNode.textContent = display.areaUnit;
		}
	}

	function isQtyInputEntity(entity, prefix)
	{
		return (new RegExp('^' + prefix + '-\\d+$')).test(entity);
	}

	function syncDisplayPiecesAttr(itemData, piecesValue)
	{
		var row = document.getElementById('basket-item-' + itemData.ID);
		if (row && piecesValue !== '') {
			row.setAttribute('data-display-pieces', piecesValue);
		}
	}

	function applyQtyInput(target, handler)
	{
		if (!target || !target.getAttribute) {
			return;
		}

		var entity = String(target.getAttribute('data-entity') || '');
		handler(target, entity);
	}

	function debounce(fn, delay)
	{
		var timer = null;
		return function() {
			var args = arguments;
			var ctx = this;
			clearTimeout(timer);
			timer = setTimeout(function() {
				fn.apply(ctx, args);
			}, delay);
		};
	}

	function createPerItemQtyScheduler()
	{
		var timers = {};

		function clearItemTimers(itemId, exceptKind)
		{
			['pieces', 'area', 'weight'].forEach(function(kind) {
				if (exceptKind && kind === exceptKind) {
					return;
				}
				var key = itemId + ':' + kind;
				if (timers[key]) {
					clearTimeout(timers[key]);
					delete timers[key];
				}
			});
		}

		function schedule(kind, target, fn, delay)
		{
			var itemId = target && target.getAttribute
				? String(target.getAttribute('data-entity') || '').replace(/^basket-item-(?:pieces|area|weight)-/, '')
				: '';
			if (!itemId) {
				fn(target);
				return;
			}

			clearItemTimers(itemId, kind);
			var key = itemId + ':' + kind;
			timers[key] = setTimeout(function() {
				delete timers[key];
				fn(target);
			}, delay);
		}

		return {
			clearItemTimers: clearItemTimers,
			schedule: schedule
		};
	}

	BX.ready(function() {
		if (!BX.Sale || !BX.Sale.BasketComponent)
		{
			return;
		}

		var component = BX.Sale.BasketComponent;
		var qtyScheduler = createPerItemQtyScheduler();

		function getItemDataByTargetSafe(target)
		{
			if (!target || !component.getItemDataByTarget)
			{
				return null;
			}

			return enrichItemDataFromRow(component.getItemDataByTarget(target), target);
		}

		function getCurrentQuantity(itemData)
		{
			var quantityField = BX(component.ids.quantity + itemData.ID);
			if (!quantityField)
			{
				return 0;
			}

			var dataValue = quantityField.getAttribute('data-value');
			var raw = dataValue !== null ? dataValue : quantityField.value;
			var num = parseFloat(raw);
			return isNaN(num) ? 0 : num;
		}

		function correctHalfPiecesItem(itemData)
		{
			itemData = enrichItemDataById(itemData);
			if (!itemData || itemData.SHOW_RESTORE)
			{
				return;
			}

			if (!itemData.HALF_PIECES && !isBasicSheetWidthMeterItem(itemData) && !isWholeSheetItem(itemData) && !isOnlyPiecesItem(itemData) && !isHalfPiecesItem(itemData) && !isPipeMeterStepItem(itemData) && !isFreeMeterCuttingItem(itemData) && !isWholePieceMetersItem(itemData))
			{
				return;
			}

			var quantityField = BX(component.ids.quantity + itemData.ID);
			if (!quantityField)
			{
				return;
			}

			var current = getCurrentQuantity(itemData);
			var snapped = snapMetersForItem(current, itemData);
			if (Math.abs(current - snapped) < 0.0001)
			{
				updateBasketQtyDisplay(itemData, current);
				return;
			}

			setQuantityByMeters(itemData, snapped);
		}

		function correctAllHalfPiecesItems()
		{
			if (!component.items)
			{
				return;
			}

			Object.keys(component.items).forEach(function(id) {
				correctHalfPiecesItem(component.items[id]);
			});
		}

		function usesCustomLengthQuantity(itemData)
		{
			return (parseFloat(itemData && itemData.BASKET_LENGTH_PER_PIECE) || 0) > 0;
		}

		function finalizeQuantity(itemData, quantity)
		{
			// листы/прутки: шаг по длине штуки (1,5 м и т.д.), не целым метрам Bitrix
			return snapMetersForItem(quantity, itemData);
		}

		var originalGetCorrectQuantity = component.getCorrectQuantity
			? component.getCorrectQuantity.bind(component)
			: null;

		component.getCorrectQuantity = function(itemData, quantity) {
			itemData = enrichItemDataById(itemData) || itemData;
			if (usesCustomLengthQuantity(itemData)) {
				return finalizeQuantity(itemData, quantity);
			}

			return originalGetCorrectQuantity
				? originalGetCorrectQuantity(itemData, quantity)
				: parseFloat(quantity) || 0;
		};

		function setQuantityByMeters(itemData, metersQty)
		{
			if (!itemData)
			{
				return;
			}

			itemData = enrichItemDataById(itemData);
			var quantity = finalizeQuantity(itemData, metersQty);

			// пересчёт типа цены (+20%) на сервере
			if (component.actionPool) {
				component.actionPool.needFullRecalculation = true;
			}

			component.setQuantity(itemData, quantity);
		}

		function adjustByPieces(target, deltaPieces)
		{
			var itemData = getItemDataByTargetSafe(target);
			if (!itemData)
			{
				return;
			}

			var lengthPerPiece = parseFloat(itemData.BASKET_LENGTH_PER_PIECE) || 0;
			if (lengthPerPiece <= 0 || isNoLengthItem(itemData))
			{
				var current = getCurrentQuantity(itemData);
				var nextPieces = snapPiecesValue(current + deltaPieces, itemData);
				setQuantityByMeters(itemData, nextPieces);
				return;
			}

			var currentQty = getCurrentQuantity(itemData);
			var step = getPiecesStep(itemData);

			var nextQty = parseFloat((currentQty + (lengthPerPiece * deltaPieces * step)).toFixed(5));
			setQuantityByMeters(itemData, nextQty);
		}

		function adjustByArea(target, delta)
		{
			var itemData = getItemDataByTargetSafe(target);
			if (!itemData)
			{
				return;
			}

			if (isNoLengthItem(itemData))
			{
				return;
			}

			var lengthPerPiece = parseFloat(itemData.BASKET_LENGTH_PER_PIECE) || 0;
			var currentQty = getCurrentQuantity(itemData);
			var nextQty;

			// «0,5 шт» (в т.ч. лист) — шаг по полштуки, не 1 м длины
			if (isHalfPiecesItem(itemData) && lengthPerPiece > 0) {
				var halfStep = getPiecesStep(itemData);
				var halfPiecesNext = currentQty / lengthPerPiece + (delta * halfStep);
				halfPiecesNext = snapPiecesValue(halfPiecesNext, itemData);
				setQuantityByMeters(itemData, halfPiecesNext * lengthPerPiece);
				return;
			}

			if (isBasicSheetWidthMeterItem(itemData)) {
				var basicSteps = getBasicSheetWidthSteps(itemData);
				var width = parseFloat(itemData.BASKET_WIDTH) || 0;
				var currentArea = currentQty * width;
				var nextArea = Math.max(basicSteps.minArea, currentArea + (delta * basicSteps.areaStep));
				nextQty = nextArea / width;
				setQuantityByMeters(itemData, nextQty);
				return;
			}

			// трубы/прутки: +/− по 1 метру
			if (isPipeMeterStepItem(itemData))
			{
				nextQty = Math.max(1, Math.round(currentQty + delta));
				setQuantityByMeters(itemData, nextQty);
				return;
			}

			var step = getPiecesStep(itemData);

			if (lengthPerPiece > 0) {
				var pieces = currentQty / lengthPerPiece + (delta * step);
				pieces = snapPiecesValue(pieces, itemData);
				nextQty = pieces * lengthPerPiece;
			} else {
				var isQuantityFloat = component.isQuantityFloat ? component.isQuantityFloat(itemData) : true;
				var measureRatio = isQuantityFloat ? parseFloat(itemData.MEASURE_RATIO) : parseInt(itemData.MEASURE_RATIO);
				nextQty = parseFloat((currentQty + (measureRatio * delta * step)).toFixed(5));
			}

			setQuantityByMeters(itemData, nextQty);
		}

		function adjustByWeight(target, deltaKg)
		{
			var itemData = getItemDataByTargetSafe(target);
			if (!itemData)
			{
				return;
			}

			var weightPerMeter = parseFloat(itemData.BASKET_WEIGHT_PER_METER) || 0;
			if (weightPerMeter <= 0)
			{
				return;
			}

			// Моток: вес = штуки × вес штуки → ±1 кг ≈ шаг по штукам
			if (isNoLengthItem(itemData))
			{
				var currentPieces = getCurrentQuantity(itemData);
				var nextPieces = snapPiecesValue(
					currentPieces + (deltaKg > 0 ? 1 : -1),
					itemData
				);
				setQuantityByMeters(itemData, nextPieces);
				return;
			}

			var currentQty = getCurrentQuantity(itemData);
			var deltaMeters = deltaKg / weightPerMeter;
			var nextQty = parseFloat((currentQty + deltaMeters).toFixed(5));
			var snapped = finalizeQuantity(itemData, nextQty);

			// 1 кг может быть меньше шага snap — тогда шагнуть минимум на 1 м / длину штуки
			if (Math.abs(snapped - currentQty) < 0.0001)
			{
				var lengthPerPiece = parseFloat(itemData.BASKET_LENGTH_PER_PIECE) || 0;
				var bump = (lengthPerPiece > 0 && (isWholeSheetItem(itemData) || isOnlyPiecesItem(itemData) || isWholePieceMetersItem(itemData)))
					? lengthPerPiece
					: ((lengthPerPiece > 0 && isHalfPiecesItem(itemData)) ? (lengthPerPiece * 0.5) : 1);
				nextQty = parseFloat((currentQty + (deltaKg > 0 ? bump : -bump)).toFixed(5));
				snapped = finalizeQuantity(itemData, nextQty);
			}

			setQuantityByMeters(itemData, snapped);
		}

		function applyPiecesInput(target, options)
		{
			options = options || {};
			var itemData = getItemDataByTargetSafe(target);
			if (!itemData)
			{
				return;
			}

			qtyScheduler.clearItemTimers(itemData.ID);

			var raw = String(target.value || '').trim();
			if (raw === '')
			{
				if (!options.force && document.activeElement === target)
				{
					return;
				}

				updateBasketQtyDisplay(itemData, getCurrentQuantity(itemData));
				return;
			}

			var pieces = parseInputNumber(raw);
			if (pieces === null || pieces < 0)
			{
				if (!options.force && document.activeElement === target)
				{
					return;
				}

				updateBasketQtyDisplay(itemData, getCurrentQuantity(itemData));
				return;
			}

			pieces = snapPiecesValue(pieces, itemData);

			var lengthPerPiece = parseFloat(itemData.BASKET_LENGTH_PER_PIECE) || 0;
			if (lengthPerPiece <= 0)
			{
				setQuantityByMeters(itemData, pieces);
				if (options.force) {
					target.value = formatPiecesDisplay(pieces, itemData);
				}
				return;
			}

			setQuantityByMeters(itemData, pieces * lengthPerPiece);
			if (options.force) {
				target.value = formatPiecesDisplay(pieces, itemData);
			}
		}

		function applyAreaInput(target, options)
		{
			options = options || {};
			var itemData = getItemDataByTargetSafe(target);
			if (!itemData)
			{
				return;
			}

			if (isNoLengthItem(itemData))
			{
				return;
			}

			qtyScheduler.clearItemTimers(itemData.ID);

			var raw = String(target.value || '').trim();
			if (raw === '')
			{
				if (!options.force && document.activeElement === target)
				{
					return;
				}

				updateBasketQtyDisplay(itemData, getCurrentQuantity(itemData));
				return;
			}

			var area = parseInputNumber(raw);
			if (area === null || area < 0)
			{
				if (!options.force && document.activeElement === target)
				{
					return;
				}

				updateBasketQtyDisplay(itemData, getCurrentQuantity(itemData));
				return;
			}

			var width = parseFloat(itemData.BASKET_WIDTH) || 0;
			var meters = width > 0 ? (area / width) : area;
			meters = snapMetersForItem(meters, itemData);
			setQuantityByMeters(itemData, meters);
			if (options.force) {
				var display = calcBasketQtyDisplay(itemData, meters);
				target.value = display.area;
			}
		}

		function applyWeightInput(target)
		{
			var itemData = getItemDataByTargetSafe(target);
			if (!itemData)
			{
				return;
			}

			qtyScheduler.clearItemTimers(itemData.ID);

			var weight = parseInputNumber(target.value);
			if (weight === null || weight < 0)
			{
				updateBasketQtyDisplay(itemData, getCurrentQuantity(itemData));
				return;
			}

			var weightPerMeter = parseFloat(itemData.BASKET_WEIGHT_PER_METER) || 0;
			if (weightPerMeter <= 0)
			{
				return;
			}

			if (isNoLengthItem(itemData))
			{
				var piecesFromWeight = snapPiecesValue(weight / weightPerMeter, itemData);
				setQuantityByMeters(itemData, piecesFromWeight);
				return;
			}

			setQuantityByMeters(itemData, weight / weightPerMeter);
		}

		var debouncedApplyPiecesInput = function(target) {
			qtyScheduler.schedule('pieces', target, function(node) {
				applyPiecesInput(node);
			}, 250);
		};
		var debouncedApplyAreaInput = function(target) {
			qtyScheduler.schedule('area', target, function(node) {
				applyAreaInput(node);
			}, 250);
		};
		var debouncedApplyWeightInput = debounce(function(target) {
			applyWeightInput(target);
		}, 250);

		var originalApplyBasketResult = component.applyBasketResult.bind(component);
		component.applyBasketResult = function(result) {
			originalApplyBasketResult(result);
			BX.defer(correctAllHalfPiecesItems);
		};

		component.quantityPlus = function(target) {
			if (!BX.type.isDomNode(target)) {
				target = BX.proxy_context;
				if (component.clearQuantityInterval) {
					component.clearQuantityInterval();
				}
			}
			adjustByArea(target, 1);
		};

		component.quantityMinus = function(target) {
			target = BX.type.isDomNode(target) ? target : BX.proxy_context;
			adjustByArea(target, -1);
		};

		component.setQuantity = function(itemData, quantity) {
			var quantityField = BX(component.ids.quantity + itemData.ID);
			if (!quantityField)
			{
				return;
			}

			itemData = enrichItemDataFromRow(itemData, quantityField) || enrichItemDataById(itemData);
			quantity = finalizeQuantity(itemData, quantity);

			var currentQuantity = parseFloat(quantityField.getAttribute('data-value'));
			if (isNaN(currentQuantity))
			{
				currentQuantity = parseFloat(itemData.QUANTITY) || 0;
			}

			quantityField.value = quantity;
			quantityField.setAttribute('data-value', quantity);

			if (Math.abs(currentQuantity - quantity) >= 0.0001)
			{
				if (typeof component.animatePriceByQuantity === 'function')
				{
					component.animatePriceByQuantity(itemData, quantity);
				}
				if (component.actionPool && typeof component.actionPool.changeQuantity === 'function')
				{
					component.actionPool.changeQuantity(itemData.ID, quantity, currentQuantity);
				}
			}

			var item = this.items[itemData.ID] || itemData;
			item.QUANTITY = quantity;
			updateBasketQtyDisplay(item, quantity);
		};

		// Шт/вес: биндим на кнопки строки (как м/м²) — BX.bind(document) здесь не срабатывает
		function bindPiecesWeightButtons(node)
		{
			if (!BX.type.isDomNode(node))
			{
				return;
			}

			var piecesBlock = node.querySelector('[data-entity="basket-item-pieces-block"]');
			if (piecesBlock && !piecesBlock.getAttribute('data-metplus-qty-bound'))
			{
				piecesBlock.setAttribute('data-metplus-qty-bound', '1');
				var piecesMinus = piecesBlock.querySelector('[data-entity="basket-item-pieces-minus"]');
				var piecesPlus = piecesBlock.querySelector('[data-entity="basket-item-pieces-plus"]');
				if (piecesMinus)
				{
					BX.bind(piecesMinus, 'click', function(e) {
						e.preventDefault();
						adjustByPieces(piecesMinus, -1);
					});
				}
				if (piecesPlus)
				{
					BX.bind(piecesPlus, 'click', function(e) {
						e.preventDefault();
						adjustByPieces(piecesPlus, +1);
					});
				}
			}

			var weightBlock = node.querySelector('[data-entity="basket-item-weight-block"]');
			if (weightBlock && !weightBlock.getAttribute('data-metplus-qty-bound'))
			{
				weightBlock.setAttribute('data-metplus-qty-bound', '1');
				var weightMinus = weightBlock.querySelector('[data-entity="basket-item-weight-minus"]');
				var weightPlus = weightBlock.querySelector('[data-entity="basket-item-weight-plus"]');
				if (weightMinus)
				{
					BX.bind(weightMinus, 'click', function(e) {
						e.preventDefault();
						adjustByWeight(weightMinus, -1);
					});
				}
				if (weightPlus)
				{
					BX.bind(weightPlus, 'click', function(e) {
						e.preventDefault();
						adjustByWeight(weightPlus, +1);
					});
				}
			}
		}

		var originalBindQuantityEvents = component.bindQuantityEvents
			? component.bindQuantityEvents.bind(component)
			: null;
		component.bindQuantityEvents = function(node, data) {
			if (originalBindQuantityEvents)
			{
				originalBindQuantityEvents(node, data);
			}
			bindPiecesWeightButtons(node);
		};

		// уже отрисованные строки
		Object.keys(component.items || {}).forEach(function(itemId) {
			bindPiecesWeightButtons(BX(component.ids.item + itemId));
		});

		BX.bind(document, 'change', function(e) {
			applyQtyInput(e.target, function(target, entity) {
				if (isQtyInputEntity(entity, 'basket-item-pieces')) {
					applyPiecesInput(target, { force: true });
				}
				else if (isQtyInputEntity(entity, 'basket-item-area')) {
					applyAreaInput(target, { force: true });
				}
				else if (isQtyInputEntity(entity, 'basket-item-weight')) {
					applyWeightInput(target);
				}
			});
		});

		BX.bind(document, 'blur', function(e) {
			applyQtyInput(e.target, function(target, entity) {
				if (isQtyInputEntity(entity, 'basket-item-pieces')) {
					applyPiecesInput(target, { force: true });
				}
				else if (isQtyInputEntity(entity, 'basket-item-area')) {
					applyAreaInput(target, { force: true });
				}
			});
		}, true);

		BX.bind(document, 'input', function(e) {
			applyQtyInput(e.target, function(target, entity) {
				if (isQtyInputEntity(entity, 'basket-item-pieces')) {
					debouncedApplyPiecesInput(target);
				}
				else if (isQtyInputEntity(entity, 'basket-item-area')) {
					debouncedApplyAreaInput(target);
				}
				else if (isQtyInputEntity(entity, 'basket-item-weight')) {
					debouncedApplyWeightInput(target);
				}
			});
		});

		BX.bind(document, 'keydown', function(e) {
			var target = e.target;
			if (!target || !target.getAttribute || e.key !== 'Enter')
			{
				return;
			}

			var entity = String(target.getAttribute('data-entity') || '');
			if (
				isQtyInputEntity(entity, 'basket-item-pieces')
				|| isQtyInputEntity(entity, 'basket-item-area')
				|| isQtyInputEntity(entity, 'basket-item-weight')
			)
			{
				e.preventDefault();
				target.blur();
			}
		});
		BX.defer(correctAllHalfPiecesItems);
	});
})();
