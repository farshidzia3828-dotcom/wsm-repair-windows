/* Compatibility polyfills: core-js 3.51.0 (MIT), bundled locally. */
(function(){function r(e,n,t){function o(i,f){if(!n[i]){if(!e[i]){var c="function"==typeof require&&require;if(!f&&c)return c(i,!0);if(u)return u(i,!0);var a=new Error("Cannot find module '"+i+"'");throw a.code="MODULE_NOT_FOUND",a}var p=n[i]={exports:{}};e[i][0].call(p.exports,function(r){var n=e[i][1][r];return o(n||r)},p,p.exports,r,e,n,t)}return n[i].exports}for(var u="function"==typeof require&&require,i=0;i<t.length;i++)o(t[i]);return o}return r})()({1:[function(require,module,exports){
'use strict';
var parent = require('../../stable/array/from');

module.exports = parent;

},{"../../stable/array/from":150}],2:[function(require,module,exports){
'use strict';
var parent = require('../../stable/array/includes');

module.exports = parent;

},{"../../stable/array/includes":151}],3:[function(require,module,exports){
'use strict';
var parent = require('../../stable/number/is-finite');

module.exports = parent;

},{"../../stable/number/is-finite":152}],4:[function(require,module,exports){
'use strict';
var parent = require('../../stable/object/assign');

module.exports = parent;

},{"../../stable/object/assign":153}],5:[function(require,module,exports){
'use strict';
var parent = require('../../stable/string/pad-start');

module.exports = parent;

},{"../../stable/string/pad-start":154}],6:[function(require,module,exports){
'use strict';
var parent = require('../../stable/string/starts-with');

module.exports = parent;

},{"../../stable/string/starts-with":155}],7:[function(require,module,exports){
'use strict';
var parent = require('../../stable/url-search-params');

module.exports = parent;

},{"../../stable/url-search-params":156}],8:[function(require,module,exports){
'use strict';
require('../../modules/es.string.iterator');
require('../../modules/es.array.from');
var path = require('../../internals/path');

module.exports = path.Array.from;

},{"../../internals/path":105,"../../modules/es.array.from":135,"../../modules/es.string.iterator":141}],9:[function(require,module,exports){
'use strict';
require('../../modules/es.array.includes');
var entryUnbind = require('../../internals/entry-unbind');

module.exports = entryUnbind('Array', 'includes');

},{"../../internals/entry-unbind":44,"../../modules/es.array.includes":136}],10:[function(require,module,exports){
'use strict';
require('../../modules/es.number.is-finite');
var path = require('../../internals/path');

module.exports = path.Number.isFinite;

},{"../../internals/path":105,"../../modules/es.number.is-finite":138}],11:[function(require,module,exports){
'use strict';
require('../../modules/es.object.assign');
var path = require('../../internals/path');

module.exports = path.Object.assign;

},{"../../internals/path":105,"../../modules/es.object.assign":139}],12:[function(require,module,exports){
'use strict';
require('../../modules/es.string.pad-start');
var entryUnbind = require('../../internals/entry-unbind');

module.exports = entryUnbind('String', 'padStart');

},{"../../internals/entry-unbind":44,"../../modules/es.string.pad-start":142}],13:[function(require,module,exports){
'use strict';
require('../../modules/es.string.starts-with');
var entryUnbind = require('../../internals/entry-unbind');

module.exports = entryUnbind('String', 'startsWith');

},{"../../internals/entry-unbind":44,"../../modules/es.string.starts-with":143}],14:[function(require,module,exports){
'use strict';
var isCallable = require('../internals/is-callable');
var tryToString = require('../internals/try-to-string');

var $TypeError = TypeError;

// `Assert: IsCallable(argument) is true`
module.exports = function (argument) {
  if (isCallable(argument)) return argument;
  throw new $TypeError(tryToString(argument) + ' is not a function');
};

},{"../internals/is-callable":71,"../internals/try-to-string":126}],15:[function(require,module,exports){
'use strict';
var isPossiblePrototype = require('../internals/is-possible-prototype');

var $String = String;
var $TypeError = TypeError;

module.exports = function (argument) {
  if (isPossiblePrototype(argument)) return argument;
  throw new $TypeError("Can't set " + $String(argument) + ' as a prototype');
};

},{"../internals/is-possible-prototype":76}],16:[function(require,module,exports){
'use strict';
var wellKnownSymbol = require('../internals/well-known-symbol');
var create = require('../internals/object-create');
var defineProperty = require('../internals/object-define-property').f;

var UNSCOPABLES = wellKnownSymbol('unscopables');
var ArrayPrototype = Array.prototype;

// Array.prototype[@@unscopables]
// https://tc39.es/ecma262/#sec-array.prototype-@@unscopables
if (ArrayPrototype[UNSCOPABLES] === undefined) {
  defineProperty(ArrayPrototype, UNSCOPABLES, {
    configurable: true,
    value: create(null)
  });
}

// add a key to Array.prototype[@@unscopables]
module.exports = function (key) {
  ArrayPrototype[UNSCOPABLES][key] = true;
};

},{"../internals/object-create":91,"../internals/object-define-property":93,"../internals/well-known-symbol":134}],17:[function(require,module,exports){
'use strict';
var isPrototypeOf = require('../internals/object-is-prototype-of');

var $TypeError = TypeError;

module.exports = function (it, Prototype) {
  if (isPrototypeOf(Prototype, it)) return it;
  throw new $TypeError('Incorrect invocation');
};

},{"../internals/object-is-prototype-of":98}],18:[function(require,module,exports){
'use strict';
var isObject = require('../internals/is-object');

var $String = String;
var $TypeError = TypeError;

// `Assert: Type(argument) is Object`
module.exports = function (argument) {
  if (isObject(argument)) return argument;
  throw new $TypeError($String(argument) + ' is not an object');
};

},{"../internals/is-object":75}],19:[function(require,module,exports){
'use strict';
var bind = require('../internals/function-bind-context');
var call = require('../internals/function-call');
var toObject = require('../internals/to-object');
var callWithSafeIterationClosing = require('../internals/call-with-safe-iteration-closing');
var isArrayIteratorMethod = require('../internals/is-array-iterator-method');
var isConstructor = require('../internals/is-constructor');
var lengthOfArrayLike = require('../internals/length-of-array-like');
var createProperty = require('../internals/create-property');
var setArrayLength = require('../internals/array-set-length');
var getIterator = require('../internals/get-iterator-internal');
var getIteratorMethod = require('../internals/get-iterator-method-internal');
var iteratorClose = require('../internals/iterator-close');
var doesNotExceedSafeInteger = require('../internals/does-not-exceed-safe-integer');

var $Array = Array;

// `Array.from` method implementation
// https://tc39.es/ecma262/#sec-array.from
module.exports = function from(arrayLike /* , mapfn = undefined, thisArg = undefined */) {
  var IS_CONSTRUCTOR = isConstructor(this);
  var argumentsLength = arguments.length;
  var mapfn = argumentsLength > 1 ? arguments[1] : undefined;
  var mapping = mapfn !== undefined;
  if (mapping) mapfn = bind(mapfn, argumentsLength > 2 ? arguments[2] : undefined);
  var O = toObject(arrayLike);
  var iteratorMethod = getIteratorMethod(O);
  var index = 0;
  var length, result, step, iterator, next, value;
  // if the target is not iterable or it's an array with the default iterator - use a simple case
  if (iteratorMethod && !(this === $Array && isArrayIteratorMethod(iteratorMethod))) {
    result = IS_CONSTRUCTOR ? new this() : [];
    iterator = getIterator(O, iteratorMethod);
    next = iterator.next;
    for (;!(step = call(next, iterator)).done; index++) {
      try {
        doesNotExceedSafeInteger(index);
      } catch (error) {
        iteratorClose(iterator, 'throw', error);
      }
      value = mapping ? callWithSafeIterationClosing(iterator, mapfn, [step.value, index], true) : step.value;
      try {
        createProperty(result, index, value);
      } catch (error) {
        iteratorClose(iterator, 'throw', error);
      }
    }
  } else {
    length = lengthOfArrayLike(O);
    result = IS_CONSTRUCTOR ? new this(length) : $Array(length);
    for (;length > index; index++) {
      value = mapping ? mapfn(O[index], index) : O[index];
      createProperty(result, index, value);
    }
  }
  setArrayLength(result, index);
  return result;
};

},{"../internals/array-set-length":21,"../internals/call-with-safe-iteration-closing":24,"../internals/create-property":34,"../internals/does-not-exceed-safe-integer":41,"../internals/function-bind-context":50,"../internals/function-call":52,"../internals/get-iterator-internal":58,"../internals/get-iterator-method-internal":59,"../internals/is-array-iterator-method":69,"../internals/is-constructor":72,"../internals/iterator-close":80,"../internals/length-of-array-like":85,"../internals/to-object":121}],20:[function(require,module,exports){
'use strict';
var toIndexedObject = require('../internals/to-indexed-object');
var toAbsoluteIndex = require('../internals/to-absolute-index');
var lengthOfArrayLike = require('../internals/length-of-array-like');

// `Array.prototype.{ indexOf, includes }` methods implementation
var createMethod = function (IS_INCLUDES) {
  return function ($this, el, fromIndex) {
    var O = toIndexedObject($this);
    var length = lengthOfArrayLike(O);
    if (length === 0) return !IS_INCLUDES && -1;
    var index = toAbsoluteIndex(fromIndex, length);
    var value;
    // Array#includes uses SameValueZero equality algorithm
    // eslint-disable-next-line no-self-compare -- NaN check
    if (IS_INCLUDES && el !== el) while (length > index) {
      value = O[index++];
      // eslint-disable-next-line no-self-compare -- NaN check
      if (value !== value) return true;
    // Array#indexOf ignores holes, Array#includes - not
    } else for (;length > index; index++) {
      if ((IS_INCLUDES || index in O) && O[index] === el) return IS_INCLUDES || index || 0;
    } return !IS_INCLUDES && -1;
  };
};

module.exports = {
  // `Array.prototype.includes` method
  // https://tc39.es/ecma262/#sec-array.prototype.includes
  includes: createMethod(true),
  // `Array.prototype.indexOf` method
  // https://tc39.es/ecma262/#sec-array.prototype.indexof
  indexOf: createMethod(false)
};

},{"../internals/length-of-array-like":85,"../internals/to-absolute-index":117,"../internals/to-indexed-object":118}],21:[function(require,module,exports){
'use strict';
var DESCRIPTORS = require('../internals/descriptors');
var isArray = require('../internals/is-array');

var $TypeError = TypeError;
// eslint-disable-next-line es/no-object-getownpropertydescriptor -- safe
var getOwnPropertyDescriptor = Object.getOwnPropertyDescriptor;

// Safari < 13 does not throw an error in this case
var SILENT_ON_NON_WRITABLE_LENGTH_SET = DESCRIPTORS && !function () {
  // makes no sense without proper strict mode support
  if (this !== undefined) return true;
  try {
    // eslint-disable-next-line es/no-object-defineproperty -- safe
    Object.defineProperty([], 'length', { writable: false }).length = 1;
  } catch (error) {
    return error instanceof TypeError;
  }
}();

module.exports = SILENT_ON_NON_WRITABLE_LENGTH_SET ? function (O, length) {
  if (isArray(O) && !getOwnPropertyDescriptor(O, 'length').writable) {
    throw new $TypeError('Cannot set read only .length');
  } return O.length = length;
} : function (O, length) {
  return O.length = length;
};

},{"../internals/descriptors":39,"../internals/is-array":70}],22:[function(require,module,exports){
'use strict';
var uncurryThis = require('../internals/function-uncurry-this');

module.exports = uncurryThis([].slice);

},{"../internals/function-uncurry-this":56}],23:[function(require,module,exports){
'use strict';
var arraySlice = require('../internals/array-slice');

var floor = Math.floor;

var sort = function (array, comparefn) {
  var length = array.length;

  if (length < 8) {
    // insertion sort
    var i = 1;
    var element, j;

    while (i < length) {
      j = i;
      element = array[i];
      while (j && comparefn(array[j - 1], element) > 0) {
        array[j] = array[--j];
      }
      if (j !== i++) array[j] = element;
    }
  } else {
    // merge sort
    var middle = floor(length / 2);
    var left = sort(arraySlice(array, 0, middle), comparefn);
    var right = sort(arraySlice(array, middle), comparefn);
    var llength = left.length;
    var rlength = right.length;
    var lindex = 0;
    var rindex = 0;

    while (lindex < llength || rindex < rlength) {
      array[lindex + rindex] = (lindex < llength && rindex < rlength)
        ? comparefn(left[lindex], right[rindex]) <= 0 ? left[lindex++] : right[rindex++]
        : lindex < llength ? left[lindex++] : right[rindex++];
    }
  }

  return array;
};

module.exports = sort;

},{"../internals/array-slice":22}],24:[function(require,module,exports){
'use strict';
var anObject = require('../internals/an-object');
var iteratorClose = require('../internals/iterator-close');

// call something on iterator step with safe closing on error
module.exports = function (iterator, fn, value, ENTRIES) {
  try {
    return ENTRIES ? fn(anObject(value)[0], value[1]) : fn(value);
  } catch (error) {
    iteratorClose(iterator, 'throw', error);
  }
};

},{"../internals/an-object":18,"../internals/iterator-close":80}],25:[function(require,module,exports){
'use strict';
var wellKnownSymbol = require('../internals/well-known-symbol');

var ITERATOR = wellKnownSymbol('iterator');
var SAFE_CLOSING = false;

try {
  var called = 0;
  var iteratorWithReturn = {
    next: function () {
      return { done: !!called++ };
    },
    'return': function () {
      SAFE_CLOSING = true;
    }
  };
  // eslint-disable-next-line unicorn/no-immediate-mutation -- ES3 syntax limitation
  iteratorWithReturn[ITERATOR] = function () {
    return this;
  };
  // eslint-disable-next-line es/no-array-from, no-throw-literal -- required for testing
  Array.from(iteratorWithReturn, function () { throw 2; });
} catch (error) { /* empty */ }

module.exports = function (exec, SKIP_CLOSING) {
  try {
    if (!SKIP_CLOSING && !SAFE_CLOSING) return false;
  } catch (error) { return false; } // workaround of old WebKit + `eval` bug
  var ITERATION_SUPPORT = false;
  try {
    var object = {};
    // eslint-disable-next-line unicorn/no-immediate-mutation -- ES3 syntax limitation
    object[ITERATOR] = function () {
      return {
        next: function () {
          return { done: ITERATION_SUPPORT = true };
        }
      };
    };
    exec(object);
  } catch (error) { /* empty */ }
  return ITERATION_SUPPORT;
};

},{"../internals/well-known-symbol":134}],26:[function(require,module,exports){
'use strict';
var uncurryThis = require('../internals/function-uncurry-this');

var toString = uncurryThis({}.toString);
var stringSlice = uncurryThis(''.slice);

module.exports = function (it) {
  return stringSlice(toString(it), 8, -1);
};

},{"../internals/function-uncurry-this":56}],27:[function(require,module,exports){
'use strict';
var TO_STRING_TAG_SUPPORT = require('../internals/to-string-tag-support');
var isCallable = require('../internals/is-callable');
var classofRaw = require('../internals/classof-raw');
var wellKnownSymbol = require('../internals/well-known-symbol');

var TO_STRING_TAG = wellKnownSymbol('toStringTag');
var $Object = Object;

// ES3 wrong here
var CORRECT_ARGUMENTS = classofRaw(function () { return arguments; }()) === 'Arguments';

// fallback for IE11 Script Access Denied error
var tryGet = function (it, key) {
  try {
    return it[key];
  } catch (error) { /* empty */ }
};

// getting tag from ES6+ `Object.prototype.toString`
module.exports = TO_STRING_TAG_SUPPORT ? classofRaw : function (it) {
  var O, tag, result;
  return it === undefined ? 'Undefined' : it === null ? 'Null'
    // @@toStringTag case
    : typeof (tag = tryGet(O = $Object(it), TO_STRING_TAG)) == 'string' ? tag
    // builtinTag case
    : CORRECT_ARGUMENTS ? classofRaw(O)
    // ES3 arguments fallback
    : (result = classofRaw(O)) === 'Object' && isCallable(O.callee) ? 'Arguments' : result;
};

},{"../internals/classof-raw":26,"../internals/is-callable":71,"../internals/to-string-tag-support":124,"../internals/well-known-symbol":134}],28:[function(require,module,exports){
'use strict';
var hasOwn = require('../internals/has-own-property');
var ownKeys = require('../internals/own-keys');
var getOwnPropertyDescriptorModule = require('../internals/object-get-own-property-descriptor');
var definePropertyModule = require('../internals/object-define-property');

module.exports = function (target, source, exceptions) {
  var keys = ownKeys(source);
  var defineProperty = definePropertyModule.f;
  var getOwnPropertyDescriptor = getOwnPropertyDescriptorModule.f;
  for (var i = 0; i < keys.length; i++) {
    var key = keys[i];
    if (!hasOwn(target, key) && !(exceptions && hasOwn(exceptions, key))) {
      defineProperty(target, key, getOwnPropertyDescriptor(source, key));
    }
  }
};

},{"../internals/has-own-property":62,"../internals/object-define-property":93,"../internals/object-get-own-property-descriptor":94,"../internals/own-keys":104}],29:[function(require,module,exports){
'use strict';
var wellKnownSymbol = require('../internals/well-known-symbol');

var MATCH = wellKnownSymbol('match');

module.exports = function (METHOD_NAME) {
  var regexp = /./;
  try {
    '/./'[METHOD_NAME](regexp);
  } catch (error1) {
    try {
      regexp[MATCH] = false;
      return '/./'[METHOD_NAME](regexp);
    } catch (error2) { /* empty */ }
  } return false;
};

},{"../internals/well-known-symbol":134}],30:[function(require,module,exports){
'use strict';
var fails = require('../internals/fails');

module.exports = !fails(function () {
  function F() { /* empty */ }
  F.prototype.constructor = null;
  // eslint-disable-next-line es/no-object-getprototypeof -- required for testing
  return Object.getPrototypeOf(new F()) !== F.prototype;
});

},{"../internals/fails":49}],31:[function(require,module,exports){
'use strict';
// `CreateIterResultObject` abstract operation
// https://tc39.es/ecma262/#sec-createiterresultobject
module.exports = function (value, done) {
  return { value: value, done: done };
};

},{}],32:[function(require,module,exports){
'use strict';
var DESCRIPTORS = require('../internals/descriptors');
var definePropertyModule = require('../internals/object-define-property');
var createPropertyDescriptor = require('../internals/create-property-descriptor');

module.exports = DESCRIPTORS ? function (object, key, value) {
  return definePropertyModule.f(object, key, createPropertyDescriptor(1, value));
} : function (object, key, value) {
  object[key] = value;
  return object;
};

},{"../internals/create-property-descriptor":33,"../internals/descriptors":39,"../internals/object-define-property":93}],33:[function(require,module,exports){
'use strict';
module.exports = function (bitmap, value) {
  return {
    enumerable: !(bitmap & 1),
    configurable: !(bitmap & 2),
    writable: !(bitmap & 4),
    value: value
  };
};

},{}],34:[function(require,module,exports){
'use strict';
var DESCRIPTORS = require('../internals/descriptors');
var definePropertyModule = require('../internals/object-define-property');
var createPropertyDescriptor = require('../internals/create-property-descriptor');

module.exports = function (object, key, value) {
  if (DESCRIPTORS) definePropertyModule.f(object, key, createPropertyDescriptor(0, value));
  else object[key] = value;
};

},{"../internals/create-property-descriptor":33,"../internals/descriptors":39,"../internals/object-define-property":93}],35:[function(require,module,exports){
'use strict';
var makeBuiltIn = require('../internals/make-built-in');
var defineProperty = require('../internals/object-define-property');

module.exports = function (target, name, descriptor) {
  if (descriptor.get) makeBuiltIn(descriptor.get, name, { getter: true });
  if (descriptor.set) makeBuiltIn(descriptor.set, name, { setter: true });
  return defineProperty.f(target, name, descriptor);
};

},{"../internals/make-built-in":86,"../internals/object-define-property":93}],36:[function(require,module,exports){
'use strict';
var isCallable = require('../internals/is-callable');
var definePropertyModule = require('../internals/object-define-property');
var makeBuiltIn = require('../internals/make-built-in');
var defineGlobalProperty = require('../internals/define-global-property');

module.exports = function (O, key, value, options) {
  if (!options) options = {};
  var simple = options.enumerable;
  var name = options.name !== undefined ? options.name : key;
  if (isCallable(value)) makeBuiltIn(value, name, options);
  if (options.global) {
    if (simple) O[key] = value;
    else defineGlobalProperty(key, value);
  } else {
    try {
      if (!options.unsafe) delete O[key];
      else if (O[key]) simple = true;
    } catch (error) { /* empty */ }
    if (simple) O[key] = value;
    else definePropertyModule.f(O, key, {
      value: value,
      enumerable: false,
      configurable: !options.nonConfigurable,
      writable: !options.nonWritable
    });
  } return O;
};

},{"../internals/define-global-property":38,"../internals/is-callable":71,"../internals/make-built-in":86,"../internals/object-define-property":93}],37:[function(require,module,exports){
'use strict';
var defineBuiltIn = require('../internals/define-built-in');

module.exports = function (target, src, options) {
  for (var key in src) defineBuiltIn(target, key, src[key], options);
  return target;
};

},{"../internals/define-built-in":36}],38:[function(require,module,exports){
'use strict';
var globalThis = require('../internals/global-this');

// eslint-disable-next-line es/no-object-defineproperty -- safe
var defineProperty = Object.defineProperty;

module.exports = function (key, value) {
  try {
    defineProperty(globalThis, key, { value: value, configurable: true, writable: true });
  } catch (error) {
    globalThis[key] = value;
  } return value;
};

},{"../internals/global-this":61}],39:[function(require,module,exports){
'use strict';
var fails = require('../internals/fails');

// Detect IE8's incomplete defineProperty implementation
module.exports = !fails(function () {
  // eslint-disable-next-line es/no-object-defineproperty -- required for testing
  return Object.defineProperty({}, 1, { get: function () { return 7; } })[1] !== 7;
});

},{"../internals/fails":49}],40:[function(require,module,exports){
'use strict';
var globalThis = require('../internals/global-this');
var isObject = require('../internals/is-object');

var document = globalThis.document;
// typeof document.createElement is 'object' in old IE
var EXISTS = isObject(document) && isObject(document.createElement);

module.exports = function (it) {
  return EXISTS ? document.createElement(it) : {};
};

},{"../internals/global-this":61,"../internals/is-object":75}],41:[function(require,module,exports){
'use strict';
var $TypeError = TypeError;
var MAX_SAFE_INTEGER = 0x1FFFFFFFFFFFFF; // 2 ** 53 - 1 == 9007199254740991

module.exports = function (it) {
  if (it > MAX_SAFE_INTEGER) throw new $TypeError('Maximum allowed index exceeded');
  return it;
};

},{}],42:[function(require,module,exports){
'use strict';
// iterable DOM collections
// flag - `iterable` interface - 'entries', 'keys', 'values', 'forEach' methods
module.exports = {
  CSSRuleList: 0,
  CSSStyleDeclaration: 0,
  CSSValueList: 0,
  ClientRectList: 0,
  DOMRectList: 0,
  DOMStringList: 0,
  DOMTokenList: 1,
  DataTransferItemList: 0,
  FileList: 0,
  HTMLAllCollection: 0,
  HTMLCollection: 0,
  HTMLFormElement: 0,
  HTMLSelectElement: 0,
  MediaList: 0,
  MimeTypeArray: 0,
  NamedNodeMap: 0,
  NodeList: 1,
  PaintRequestList: 0,
  Plugin: 0,
  PluginArray: 0,
  SVGLengthList: 0,
  SVGNumberList: 0,
  SVGPathSegList: 0,
  SVGPointList: 0,
  SVGStringList: 0,
  SVGTransformList: 0,
  SourceBufferList: 0,
  StyleSheetList: 0,
  TextTrackCueList: 0,
  TextTrackList: 0,
  TouchList: 0
};

},{}],43:[function(require,module,exports){
'use strict';
// in old WebKit versions, `element.classList` is not an instance of global `DOMTokenList`
var documentCreateElement = require('../internals/document-create-element');

var classList = documentCreateElement('span').classList;
var DOMTokenListPrototype = classList && classList.constructor && classList.constructor.prototype;

module.exports = DOMTokenListPrototype === Object.prototype ? undefined : DOMTokenListPrototype;

},{"../internals/document-create-element":40}],44:[function(require,module,exports){
'use strict';
var globalThis = require('../internals/global-this');
var uncurryThis = require('../internals/function-uncurry-this');

module.exports = function (CONSTRUCTOR, METHOD) {
  return uncurryThis(globalThis[CONSTRUCTOR].prototype[METHOD]);
};

},{"../internals/function-uncurry-this":56,"../internals/global-this":61}],45:[function(require,module,exports){
'use strict';
// IE8- don't enum bug keys
module.exports = [
  'constructor',
  'hasOwnProperty',
  'isPrototypeOf',
  'propertyIsEnumerable',
  'toLocaleString',
  'toString',
  'valueOf'
];

},{}],46:[function(require,module,exports){
'use strict';
var globalThis = require('../internals/global-this');

var navigator = globalThis.navigator;
var userAgent = navigator && navigator.userAgent;

module.exports = userAgent ? String(userAgent) : '';

},{"../internals/global-this":61}],47:[function(require,module,exports){
'use strict';
var globalThis = require('../internals/global-this');
var userAgent = require('../internals/environment-user-agent');

var process = globalThis.process;
var Deno = globalThis.Deno;
var versions = process && process.versions || Deno && Deno.version;
var v8 = versions && versions.v8;
var match, version;

if (v8) {
  match = v8.split('.');
  // in old Chrome, versions of V8 isn't V8 = Chrome / 10
  // but their correct versions are not interesting for us
  version = match[0] > 0 && match[0] < 4 ? 1 : +(match[0] + match[1]);
}

// BrowserFS NodeJS `process` polyfill incorrectly set `.v8` to `0.0`
// so check `userAgent` even if `.v8` exists, but 0
if (!version && userAgent) {
  match = userAgent.match(/Edge\/(\d+)/);
  if (!match || match[1] >= 74) {
    match = userAgent.match(/Chrome\/(\d+)/);
    if (match) version = +match[1];
  }
}

module.exports = version;

},{"../internals/environment-user-agent":46,"../internals/global-this":61}],48:[function(require,module,exports){
'use strict';
var globalThis = require('../internals/global-this');
var getOwnPropertyDescriptor = require('../internals/object-get-own-property-descriptor').f;
var createNonEnumerableProperty = require('../internals/create-non-enumerable-property');
var defineBuiltIn = require('../internals/define-built-in');
var defineGlobalProperty = require('../internals/define-global-property');
var copyConstructorProperties = require('../internals/copy-constructor-properties');
var isForced = require('../internals/is-forced');

/*
  options.target         - name of the target object
  options.global         - target is the global object
  options.stat           - export as static methods of target
  options.proto          - export as prototype methods of target
  options.real           - real prototype method for the `pure` version
  options.forced         - export even if the native feature is available
  options.bind           - bind methods to the target, required for the `pure` version
  options.wrap           - wrap constructors to preventing global pollution, required for the `pure` version
  options.unsafe         - use the simple assignment of property instead of delete + defineProperty
  options.sham           - add a flag to not completely full polyfills
  options.enumerable     - export as enumerable property
  options.dontCallGetSet - prevent calling a getter on target
  options.name           - the .name of the function if it does not match the key
*/
module.exports = function (options, source) {
  var TARGET = options.target;
  var GLOBAL = options.global;
  var STATIC = options.stat;
  var FORCED, target, key, targetProperty, sourceProperty, descriptor;
  if (GLOBAL) {
    target = globalThis;
  } else if (STATIC) {
    target = globalThis[TARGET] || defineGlobalProperty(TARGET, {});
  } else {
    target = globalThis[TARGET] && globalThis[TARGET].prototype;
  }
  if (target) for (key in source) {
    sourceProperty = source[key];
    if (options.dontCallGetSet) {
      descriptor = getOwnPropertyDescriptor(target, key);
      targetProperty = descriptor && descriptor.value;
    } else targetProperty = target[key];
    FORCED = isForced(GLOBAL ? key : TARGET + (STATIC ? '.' : '#') + key, options.forced);
    // contained in target
    if (!FORCED && targetProperty !== undefined) {
      if (typeof sourceProperty == typeof targetProperty) continue;
      copyConstructorProperties(sourceProperty, targetProperty);
    }
    // add a flag to not completely full polyfills
    if (options.sham || (targetProperty && targetProperty.sham)) {
      createNonEnumerableProperty(sourceProperty, 'sham', true);
    }
    defineBuiltIn(target, key, sourceProperty, options);
  }
};

},{"../internals/copy-constructor-properties":28,"../internals/create-non-enumerable-property":32,"../internals/define-built-in":36,"../internals/define-global-property":38,"../internals/global-this":61,"../internals/is-forced":73,"../internals/object-get-own-property-descriptor":94}],49:[function(require,module,exports){
'use strict';
module.exports = function (exec) {
  try {
    return !!exec();
  } catch (error) {
    return true;
  }
};

},{}],50:[function(require,module,exports){
'use strict';
var uncurryThis = require('../internals/function-uncurry-this-clause');
var aCallable = require('../internals/a-callable');
var NATIVE_BIND = require('../internals/function-bind-native');

var bind = uncurryThis(uncurryThis.bind);

// optional / simple context binding
module.exports = function (fn, that) {
  aCallable(fn);
  return that === undefined ? fn : NATIVE_BIND ? bind(fn, that) : function (/* ...args */) {
    return fn.apply(that, arguments);
  };
};

},{"../internals/a-callable":14,"../internals/function-bind-native":51,"../internals/function-uncurry-this-clause":55}],51:[function(require,module,exports){
'use strict';
var fails = require('../internals/fails');

module.exports = !fails(function () {
  // eslint-disable-next-line es/no-function-prototype-bind -- safe
  var test = function () { /* empty */ }.bind();
  // eslint-disable-next-line no-prototype-builtins -- safe
  return typeof test != 'function' || test.hasOwnProperty('prototype');
});

},{"../internals/fails":49}],52:[function(require,module,exports){
'use strict';
var NATIVE_BIND = require('../internals/function-bind-native');

var call = Function.prototype.call;
// eslint-disable-next-line es/no-function-prototype-bind -- safe
module.exports = NATIVE_BIND ? call.bind(call) : function () {
  return call.apply(call, arguments);
};

},{"../internals/function-bind-native":51}],53:[function(require,module,exports){
'use strict';
var DESCRIPTORS = require('../internals/descriptors');
var hasOwn = require('../internals/has-own-property');

var FunctionPrototype = Function.prototype;
// eslint-disable-next-line es/no-object-getownpropertydescriptor -- safe
var getDescriptor = DESCRIPTORS && Object.getOwnPropertyDescriptor;

var EXISTS = hasOwn(FunctionPrototype, 'name');
// additional protection from minified / mangled / dropped function names
var PROPER = EXISTS && function something() { /* empty */ }.name === 'something';
var CONFIGURABLE = EXISTS && (!DESCRIPTORS || (DESCRIPTORS && getDescriptor(FunctionPrototype, 'name').configurable));

module.exports = {
  EXISTS: EXISTS,
  PROPER: PROPER,
  CONFIGURABLE: CONFIGURABLE
};

},{"../internals/descriptors":39,"../internals/has-own-property":62}],54:[function(require,module,exports){
'use strict';
var uncurryThis = require('../internals/function-uncurry-this');
var aCallable = require('../internals/a-callable');

module.exports = function (object, key, method) {
  try {
    // eslint-disable-next-line es/no-object-getownpropertydescriptor -- safe
    return uncurryThis(aCallable(Object.getOwnPropertyDescriptor(object, key)[method]));
  } catch (error) { /* empty */ }
};

},{"../internals/a-callable":14,"../internals/function-uncurry-this":56}],55:[function(require,module,exports){
'use strict';
var classofRaw = require('../internals/classof-raw');
var uncurryThis = require('../internals/function-uncurry-this');

module.exports = function (fn) {
  // Nashorn bug:
  //   https://github.com/zloirock/core-js/issues/1128
  //   https://github.com/zloirock/core-js/issues/1130
  if (classofRaw(fn) === 'Function') return uncurryThis(fn);
};

},{"../internals/classof-raw":26,"../internals/function-uncurry-this":56}],56:[function(require,module,exports){
'use strict';
var NATIVE_BIND = require('../internals/function-bind-native');

var FunctionPrototype = Function.prototype;
var call = FunctionPrototype.call;
// eslint-disable-next-line es/no-function-prototype-bind -- safe
var uncurryThisWithBind = NATIVE_BIND && FunctionPrototype.bind.bind(call, call);

module.exports = NATIVE_BIND ? uncurryThisWithBind : function (fn) {
  return function () {
    return call.apply(fn, arguments);
  };
};

},{"../internals/function-bind-native":51}],57:[function(require,module,exports){
'use strict';
var globalThis = require('../internals/global-this');
var isCallable = require('../internals/is-callable');

var aFunction = function (argument) {
  return isCallable(argument) ? argument : undefined;
};

module.exports = function (namespace, method) {
  return arguments.length < 2 ? aFunction(globalThis[namespace]) : globalThis[namespace] && globalThis[namespace][method];
};

},{"../internals/global-this":61,"../internals/is-callable":71}],58:[function(require,module,exports){
'use strict';
var call = require('../internals/function-call');
var isCallable = require('../internals/is-callable');
var anObject = require('../internals/an-object');
var tryToString = require('../internals/try-to-string');
var getIteratorMethod = require('../internals/get-iterator-method-internal');

var $TypeError = TypeError;

module.exports = function (argument, usingIterator) {
  var iteratorMethod = arguments.length < 2 ? getIteratorMethod(argument) : usingIterator;
  if (isCallable(iteratorMethod)) return anObject(call(iteratorMethod, argument));
  throw new $TypeError(tryToString(argument) + ' is not iterable');
};

},{"../internals/an-object":18,"../internals/function-call":52,"../internals/get-iterator-method-internal":59,"../internals/is-callable":71,"../internals/try-to-string":126}],59:[function(require,module,exports){
'use strict';
var classof = require('../internals/classof-raw');
var isNullOrUndefined = require('../internals/is-null-or-undefined');
var getMethod = require('../internals/get-method');
var wellKnownSymbol = require('../internals/well-known-symbol');

var ITERATOR = wellKnownSymbol('iterator');
var ArrayPrototype = Array.prototype;

module.exports = function (it) {
  if (!isNullOrUndefined(it)) return getMethod(it, ITERATOR)
    || getMethod(it, '@@iterator')
    || (classof(it) === 'Arguments' ? ArrayPrototype[ITERATOR] : undefined);
};

},{"../internals/classof-raw":26,"../internals/get-method":60,"../internals/is-null-or-undefined":74,"../internals/well-known-symbol":134}],60:[function(require,module,exports){
'use strict';
var aCallable = require('../internals/a-callable');
var isNullOrUndefined = require('../internals/is-null-or-undefined');

// `GetMethod` abstract operation
// https://tc39.es/ecma262/#sec-getmethod
module.exports = function (V, P) {
  var func = V[P];
  return isNullOrUndefined(func) ? undefined : aCallable(func);
};

},{"../internals/a-callable":14,"../internals/is-null-or-undefined":74}],61:[function(require,module,exports){
(function (global){(function (){
'use strict';
var check = function (it) {
  return it && it.Math === Math && it;
};

// https://github.com/zloirock/core-js/issues/86#issuecomment-115759028
module.exports =
  // eslint-disable-next-line es/no-global-this -- safe
  check(typeof globalThis == 'object' && globalThis) ||
  check(typeof window == 'object' && window) ||
  // eslint-disable-next-line no-restricted-globals -- safe
  check(typeof self == 'object' && self) ||
  check(typeof global == 'object' && global) ||
  check(typeof this == 'object' && this) ||
  // eslint-disable-next-line no-new-func -- fallback
  (function () { return this; })() || Function('return this')();

}).call(this)}).call(this,typeof global !== "undefined" ? global : typeof self !== "undefined" ? self : typeof window !== "undefined" ? window : {})
},{}],62:[function(require,module,exports){
'use strict';
var uncurryThis = require('../internals/function-uncurry-this');
var toObject = require('../internals/to-object');

var hasOwnProperty = uncurryThis({}.hasOwnProperty);

// `HasOwnProperty` abstract operation
// https://tc39.es/ecma262/#sec-hasownproperty
// eslint-disable-next-line es/no-object-hasown -- safe
module.exports = Object.hasOwn || function hasOwn(it, key) {
  return hasOwnProperty(toObject(it), key);
};

},{"../internals/function-uncurry-this":56,"../internals/to-object":121}],63:[function(require,module,exports){
'use strict';
module.exports = {};

},{}],64:[function(require,module,exports){
'use strict';
var getBuiltIn = require('../internals/get-built-in');

module.exports = getBuiltIn('document', 'documentElement');

},{"../internals/get-built-in":57}],65:[function(require,module,exports){
'use strict';
var DESCRIPTORS = require('../internals/descriptors');
var fails = require('../internals/fails');
var createElement = require('../internals/document-create-element');

// Thanks to IE8 for its funny defineProperty
module.exports = !DESCRIPTORS && !fails(function () {
  // eslint-disable-next-line es/no-object-defineproperty -- required for testing
  return Object.defineProperty(createElement('div'), 'a', {
    get: function () { return 7; }
  }).a !== 7;
});

},{"../internals/descriptors":39,"../internals/document-create-element":40,"../internals/fails":49}],66:[function(require,module,exports){
'use strict';
var uncurryThis = require('../internals/function-uncurry-this');
var fails = require('../internals/fails');
var classof = require('../internals/classof-raw');

var $Object = Object;
var split = uncurryThis(''.split);

// fallback for non-array-like ES3 and non-enumerable old V8 strings
module.exports = fails(function () {
  // throws an error in rhino, see https://github.com/mozilla/rhino/issues/346
  // eslint-disable-next-line no-prototype-builtins -- safe
  return !$Object('z').propertyIsEnumerable(0);
}) ? function (it) {
  return classof(it) === 'String' ? split(it, '') : $Object(it);
} : $Object;

},{"../internals/classof-raw":26,"../internals/fails":49,"../internals/function-uncurry-this":56}],67:[function(require,module,exports){
'use strict';
var uncurryThis = require('../internals/function-uncurry-this');
var isCallable = require('../internals/is-callable');
var store = require('../internals/shared-store');

var functionToString = uncurryThis(Function.toString);

// this helper broken in `core-js@3.4.1-3.4.4`, so we can't use `shared` helper
if (!isCallable(store.inspectSource)) {
  store.inspectSource = function (it) {
    return functionToString(it);
  };
}

module.exports = store.inspectSource;

},{"../internals/function-uncurry-this":56,"../internals/is-callable":71,"../internals/shared-store":110}],68:[function(require,module,exports){
'use strict';
var NATIVE_WEAK_MAP = require('../internals/weak-map-basic-detection');
var globalThis = require('../internals/global-this');
var isObject = require('../internals/is-object');
var createNonEnumerableProperty = require('../internals/create-non-enumerable-property');
var hasOwn = require('../internals/has-own-property');
var shared = require('../internals/shared-store');
var sharedKey = require('../internals/shared-key');
var hiddenKeys = require('../internals/hidden-keys');

var OBJECT_ALREADY_INITIALIZED = 'Object already initialized';
var TypeError = globalThis.TypeError;
var WeakMap = globalThis.WeakMap;
var set, get, has;

var enforce = function (it) {
  return has(it) ? get(it) : set(it, {});
};

var getterFor = function (TYPE) {
  return function (it) {
    var state;
    if (!isObject(it) || (state = get(it)).type !== TYPE) {
      throw new TypeError('Incompatible receiver, ' + TYPE + ' required');
    } return state;
  };
};

if (NATIVE_WEAK_MAP || shared.state) {
  var store = shared.state || (shared.state = new WeakMap());
  /* eslint-disable no-self-assign -- prototype methods protection */
  store.get = store.get;
  store.has = store.has;
  store.set = store.set;
  /* eslint-enable no-self-assign -- prototype methods protection */
  set = function (it, metadata) {
    if (store.has(it)) throw new TypeError(OBJECT_ALREADY_INITIALIZED);
    metadata.facade = it;
    store.set(it, metadata);
    return metadata;
  };
  get = function (it) {
    return store.get(it) || {};
  };
  has = function (it) {
    return store.has(it);
  };
} else {
  var STATE = sharedKey('state');
  hiddenKeys[STATE] = true;
  set = function (it, metadata) {
    if (hasOwn(it, STATE)) throw new TypeError(OBJECT_ALREADY_INITIALIZED);
    metadata.facade = it;
    createNonEnumerableProperty(it, STATE, metadata);
    return metadata;
  };
  get = function (it) {
    return hasOwn(it, STATE) ? it[STATE] : {};
  };
  has = function (it) {
    return hasOwn(it, STATE);
  };
}

module.exports = {
  set: set,
  get: get,
  has: has,
  enforce: enforce,
  getterFor: getterFor
};

},{"../internals/create-non-enumerable-property":32,"../internals/global-this":61,"../internals/has-own-property":62,"../internals/hidden-keys":63,"../internals/is-object":75,"../internals/shared-key":109,"../internals/shared-store":110,"../internals/weak-map-basic-detection":133}],69:[function(require,module,exports){
'use strict';
var wellKnownSymbol = require('../internals/well-known-symbol');
var Iterators = require('../internals/iterators');

var ITERATOR = wellKnownSymbol('iterator');
var ArrayPrototype = Array.prototype;

// check on default Array iterator
module.exports = function (it) {
  return it !== undefined && (Iterators.Array === it || ArrayPrototype[ITERATOR] === it);
};

},{"../internals/iterators":84,"../internals/well-known-symbol":134}],70:[function(require,module,exports){
'use strict';
var classof = require('../internals/classof-raw');

// `IsArray` abstract operation
// https://tc39.es/ecma262/#sec-isarray
// eslint-disable-next-line es/no-array-isarray -- safe
module.exports = Array.isArray || function isArray(argument) {
  return classof(argument) === 'Array';
};

},{"../internals/classof-raw":26}],71:[function(require,module,exports){
'use strict';
// https://tc39.es/ecma262/#sec-IsHTMLDDA-internal-slot
var documentAll = typeof document == 'object' && document.all;

// `IsCallable` abstract operation
// https://tc39.es/ecma262/#sec-iscallable
// eslint-disable-next-line unicorn/no-typeof-undefined -- required for testing
module.exports = typeof documentAll == 'undefined' && documentAll !== undefined ? function (argument) {
  return typeof argument == 'function' || argument === documentAll;
} : function (argument) {
  return typeof argument == 'function';
};

},{}],72:[function(require,module,exports){
'use strict';
var uncurryThis = require('../internals/function-uncurry-this');
var fails = require('../internals/fails');
var isCallable = require('../internals/is-callable');
var classof = require('../internals/classof');
var getBuiltIn = require('../internals/get-built-in');
var inspectSource = require('../internals/inspect-source');

var noop = function () { /* empty */ };
var construct = getBuiltIn('Reflect', 'construct');
var constructorRegExp = /^\s*(?:class|function)\b/;
var exec = uncurryThis(constructorRegExp.exec);
var INCORRECT_TO_STRING = !constructorRegExp.test(noop);

var isConstructorModern = function isConstructor(argument) {
  if (!isCallable(argument)) return false;
  try {
    construct(noop, [], argument);
    return true;
  } catch (error) {
    return false;
  }
};

var isConstructorLegacy = function isConstructor(argument) {
  if (!isCallable(argument)) return false;
  switch (classof(argument)) {
    case 'AsyncFunction':
    case 'GeneratorFunction':
    case 'AsyncGeneratorFunction': return false;
  }
  try {
    // we can't check .prototype since constructors produced by .bind haven't it
    // `Function#toString` throws on some built-it function in some legacy engines
    // (for example, `DOMQuad` and similar in FF41-)
    return INCORRECT_TO_STRING || !!exec(constructorRegExp, inspectSource(argument));
  } catch (error) {
    return true;
  }
};

isConstructorLegacy.sham = true;

// `IsConstructor` abstract operation
// https://tc39.es/ecma262/#sec-isconstructor
module.exports = !construct || fails(function () {
  var called;
  return isConstructorModern(isConstructorModern.call)
    || !isConstructorModern(Object)
    || !isConstructorModern(function () { called = true; })
    || called;
}) ? isConstructorLegacy : isConstructorModern;

},{"../internals/classof":27,"../internals/fails":49,"../internals/function-uncurry-this":56,"../internals/get-built-in":57,"../internals/inspect-source":67,"../internals/is-callable":71}],73:[function(require,module,exports){
'use strict';
var fails = require('../internals/fails');
var isCallable = require('../internals/is-callable');

var replacement = /#|\.prototype\./;

var isForced = function (feature, detection) {
  var value = data[normalize(feature)];
  return value === POLYFILL ? true
    : value === NATIVE ? false
    : isCallable(detection) ? fails(detection)
    : !!detection;
};

var normalize = isForced.normalize = function (string) {
  return String(string).replace(replacement, '.').toLowerCase();
};

var data = isForced.data = {};
var NATIVE = isForced.NATIVE = 'N';
var POLYFILL = isForced.POLYFILL = 'P';

module.exports = isForced;

},{"../internals/fails":49,"../internals/is-callable":71}],74:[function(require,module,exports){
'use strict';
// we can't use just `it == null` since of `document.all` special case
// https://tc39.es/ecma262/#sec-IsHTMLDDA-internal-slot-aec
module.exports = function (it) {
  return it === null || it === undefined;
};

},{}],75:[function(require,module,exports){
'use strict';
var isCallable = require('../internals/is-callable');

module.exports = function (it) {
  return typeof it == 'object' ? it !== null : isCallable(it);
};

},{"../internals/is-callable":71}],76:[function(require,module,exports){
'use strict';
var isObject = require('../internals/is-object');

module.exports = function (argument) {
  return isObject(argument) || argument === null;
};

},{"../internals/is-object":75}],77:[function(require,module,exports){
'use strict';
module.exports = false;

},{}],78:[function(require,module,exports){
'use strict';
var isObject = require('../internals/is-object');
var classof = require('../internals/classof-raw');
var wellKnownSymbol = require('../internals/well-known-symbol');

var MATCH = wellKnownSymbol('match');

// `IsRegExp` abstract operation
// https://tc39.es/ecma262/#sec-isregexp
module.exports = function (it) {
  var isRegExp;
  return isObject(it) && ((isRegExp = it[MATCH]) !== undefined ? !!isRegExp : classof(it) === 'RegExp');
};

},{"../internals/classof-raw":26,"../internals/is-object":75,"../internals/well-known-symbol":134}],79:[function(require,module,exports){
'use strict';
var getBuiltIn = require('../internals/get-built-in');
var isCallable = require('../internals/is-callable');
var isPrototypeOf = require('../internals/object-is-prototype-of');
var USE_SYMBOL_AS_UID = require('../internals/use-symbol-as-uid');

var $Object = Object;

module.exports = USE_SYMBOL_AS_UID ? function (it) {
  return typeof it == 'symbol';
} : function (it) {
  var $Symbol = getBuiltIn('Symbol');
  return isCallable($Symbol) && isPrototypeOf($Symbol.prototype, $Object(it));
};

},{"../internals/get-built-in":57,"../internals/is-callable":71,"../internals/object-is-prototype-of":98,"../internals/use-symbol-as-uid":130}],80:[function(require,module,exports){
'use strict';
var call = require('../internals/function-call');
var anObject = require('../internals/an-object');
var getMethod = require('../internals/get-method');

module.exports = function (iterator, kind, value) {
  var innerResult, innerError;
  anObject(iterator);
  try {
    innerResult = getMethod(iterator, 'return');
    if (!innerResult) {
      if (kind === 'throw') throw value;
      return value;
    }
    innerResult = call(innerResult, iterator);
  } catch (error) {
    innerError = true;
    innerResult = error;
  }
  if (kind === 'throw') throw value;
  if (innerError) throw innerResult;
  anObject(innerResult);
  return value;
};

},{"../internals/an-object":18,"../internals/function-call":52,"../internals/get-method":60}],81:[function(require,module,exports){
'use strict';
var IteratorPrototype = require('../internals/iterators-core').IteratorPrototype;
var create = require('../internals/object-create');
var createPropertyDescriptor = require('../internals/create-property-descriptor');
var setToStringTag = require('../internals/set-to-string-tag');
var Iterators = require('../internals/iterators');

var returnThis = function () { return this; };

module.exports = function (IteratorConstructor, NAME, next, ENUMERABLE_NEXT) {
  var TO_STRING_TAG = NAME + ' Iterator';
  IteratorConstructor.prototype = create(IteratorPrototype, { next: createPropertyDescriptor(+!ENUMERABLE_NEXT, next) });
  setToStringTag(IteratorConstructor, TO_STRING_TAG, false, true);
  Iterators[TO_STRING_TAG] = returnThis;
  return IteratorConstructor;
};

},{"../internals/create-property-descriptor":33,"../internals/iterators":84,"../internals/iterators-core":83,"../internals/object-create":91,"../internals/set-to-string-tag":108}],82:[function(require,module,exports){
'use strict';
var $ = require('../internals/export');
var call = require('../internals/function-call');
var IS_PURE = require('../internals/is-pure');
var FunctionName = require('../internals/function-name');
var isCallable = require('../internals/is-callable');
var createIteratorConstructor = require('../internals/iterator-create-constructor');
var getPrototypeOf = require('../internals/object-get-prototype-of');
var setPrototypeOf = require('../internals/object-set-prototype-of');
var setToStringTag = require('../internals/set-to-string-tag');
var createNonEnumerableProperty = require('../internals/create-non-enumerable-property');
var defineBuiltIn = require('../internals/define-built-in');
var wellKnownSymbol = require('../internals/well-known-symbol');
var Iterators = require('../internals/iterators');
var IteratorsCore = require('../internals/iterators-core');

var PROPER_FUNCTION_NAME = FunctionName.PROPER;
var CONFIGURABLE_FUNCTION_NAME = FunctionName.CONFIGURABLE;
var IteratorPrototype = IteratorsCore.IteratorPrototype;
var BUGGY_SAFARI_ITERATORS = IteratorsCore.BUGGY_SAFARI_ITERATORS;
var ITERATOR = wellKnownSymbol('iterator');
var KEYS = 'keys';
var VALUES = 'values';
var ENTRIES = 'entries';

var returnThis = function () { return this; };

module.exports = function (Iterable, NAME, IteratorConstructor, next, DEFAULT, IS_SET, FORCED) {
  createIteratorConstructor(IteratorConstructor, NAME, next);

  var getIterationMethod = function (KIND) {
    if (KIND === DEFAULT && defaultIterator) return defaultIterator;
    if (!BUGGY_SAFARI_ITERATORS && KIND && KIND in IterablePrototype) return IterablePrototype[KIND];

    switch (KIND) {
      case KEYS: return function keys() { return new IteratorConstructor(this, KIND); };
      case VALUES: return function values() { return new IteratorConstructor(this, KIND); };
      case ENTRIES: return function entries() { return new IteratorConstructor(this, KIND); };
    }

    return function () { return new IteratorConstructor(this); };
  };

  var TO_STRING_TAG = NAME + ' Iterator';
  var INCORRECT_VALUES_NAME = false;
  var IterablePrototype = Iterable.prototype;
  var nativeIterator = IterablePrototype[ITERATOR]
    || IterablePrototype['@@iterator']
    || DEFAULT && IterablePrototype[DEFAULT];
  var defaultIterator = !BUGGY_SAFARI_ITERATORS && nativeIterator || getIterationMethod(DEFAULT);
  var anyNativeIterator = NAME === 'Array' ? IterablePrototype.entries || nativeIterator : nativeIterator;
  var CurrentIteratorPrototype, methods, KEY;

  // fix native
  if (anyNativeIterator) {
    CurrentIteratorPrototype = getPrototypeOf(anyNativeIterator.call(new Iterable()));
    if (CurrentIteratorPrototype !== Object.prototype && CurrentIteratorPrototype.next) {
      if (!IS_PURE && getPrototypeOf(CurrentIteratorPrototype) !== IteratorPrototype) {
        if (setPrototypeOf) {
          setPrototypeOf(CurrentIteratorPrototype, IteratorPrototype);
        } else if (!isCallable(CurrentIteratorPrototype[ITERATOR])) {
          defineBuiltIn(CurrentIteratorPrototype, ITERATOR, returnThis);
        }
      }
      // Set @@toStringTag to native iterators
      setToStringTag(CurrentIteratorPrototype, TO_STRING_TAG, true, true);
      if (IS_PURE) Iterators[TO_STRING_TAG] = returnThis;
    }
  }

  // fix Array.prototype.{ values, @@iterator }.name in V8 / FF
  if (PROPER_FUNCTION_NAME && DEFAULT === VALUES && nativeIterator && nativeIterator.name !== VALUES) {
    if (!IS_PURE && CONFIGURABLE_FUNCTION_NAME) {
      createNonEnumerableProperty(IterablePrototype, 'name', VALUES);
    } else {
      INCORRECT_VALUES_NAME = true;
      defaultIterator = function values() { return call(nativeIterator, this); };
    }
  }

  // export additional methods
  if (DEFAULT) {
    methods = {
      values: getIterationMethod(VALUES),
      keys: IS_SET ? defaultIterator : getIterationMethod(KEYS),
      entries: getIterationMethod(ENTRIES)
    };
    if (FORCED) for (KEY in methods) {
      if (BUGGY_SAFARI_ITERATORS || INCORRECT_VALUES_NAME || !(KEY in IterablePrototype)) {
        defineBuiltIn(IterablePrototype, KEY, methods[KEY]);
      }
    } else $({ target: NAME, proto: true, forced: BUGGY_SAFARI_ITERATORS || INCORRECT_VALUES_NAME }, methods);
  }

  // define iterator
  if ((!IS_PURE || FORCED) && IterablePrototype[ITERATOR] !== defaultIterator) {
    defineBuiltIn(IterablePrototype, ITERATOR, defaultIterator, { name: DEFAULT });
  }
  Iterators[NAME] = defaultIterator;

  return methods;
};

},{"../internals/create-non-enumerable-property":32,"../internals/define-built-in":36,"../internals/export":48,"../internals/function-call":52,"../internals/function-name":53,"../internals/is-callable":71,"../internals/is-pure":77,"../internals/iterator-create-constructor":81,"../internals/iterators":84,"../internals/iterators-core":83,"../internals/object-get-prototype-of":97,"../internals/object-set-prototype-of":102,"../internals/set-to-string-tag":108,"../internals/well-known-symbol":134}],83:[function(require,module,exports){
'use strict';
var fails = require('../internals/fails');
var isCallable = require('../internals/is-callable');
var isObject = require('../internals/is-object');
var create = require('../internals/object-create');
var getPrototypeOf = require('../internals/object-get-prototype-of');
var defineBuiltIn = require('../internals/define-built-in');
var wellKnownSymbol = require('../internals/well-known-symbol');
var IS_PURE = require('../internals/is-pure');

var ITERATOR = wellKnownSymbol('iterator');
var BUGGY_SAFARI_ITERATORS = false;

// `%IteratorPrototype%` object
// https://tc39.es/ecma262/#sec-%iteratorprototype%-object
var IteratorPrototype, PrototypeOfArrayIteratorPrototype, arrayIterator;

/* eslint-disable es/no-array-prototype-keys -- safe */
if ([].keys) {
  arrayIterator = [].keys();
  // Safari 8 has buggy iterators w/o `next`
  if (!('next' in arrayIterator)) BUGGY_SAFARI_ITERATORS = true;
  else {
    PrototypeOfArrayIteratorPrototype = getPrototypeOf(getPrototypeOf(arrayIterator));
    if (PrototypeOfArrayIteratorPrototype !== Object.prototype) IteratorPrototype = PrototypeOfArrayIteratorPrototype;
  }
}

var NEW_ITERATOR_PROTOTYPE = !isObject(IteratorPrototype) || fails(function () {
  var test = {};
  // FF44- legacy iterators case
  return IteratorPrototype[ITERATOR].call(test) !== test;
});

if (NEW_ITERATOR_PROTOTYPE) IteratorPrototype = {};
else if (IS_PURE) IteratorPrototype = create(IteratorPrototype);

// `%IteratorPrototype%[@@iterator]()` method
// https://tc39.es/ecma262/#sec-%iteratorprototype%-@@iterator
if (!isCallable(IteratorPrototype[ITERATOR])) {
  defineBuiltIn(IteratorPrototype, ITERATOR, function () {
    return this;
  });
}

module.exports = {
  IteratorPrototype: IteratorPrototype,
  BUGGY_SAFARI_ITERATORS: BUGGY_SAFARI_ITERATORS
};

},{"../internals/define-built-in":36,"../internals/fails":49,"../internals/is-callable":71,"../internals/is-object":75,"../internals/is-pure":77,"../internals/object-create":91,"../internals/object-get-prototype-of":97,"../internals/well-known-symbol":134}],84:[function(require,module,exports){
'use strict';
module.exports = Object.create ? Object.create(null) : {};

},{}],85:[function(require,module,exports){
'use strict';
var toLength = require('../internals/to-length');

// `LengthOfArrayLike` abstract operation
// https://tc39.es/ecma262/#sec-lengthofarraylike
module.exports = function (obj) {
  return toLength(obj.length);
};

},{"../internals/to-length":120}],86:[function(require,module,exports){
'use strict';
var uncurryThis = require('../internals/function-uncurry-this');
var fails = require('../internals/fails');
var isCallable = require('../internals/is-callable');
var hasOwn = require('../internals/has-own-property');
var DESCRIPTORS = require('../internals/descriptors');
var CONFIGURABLE_FUNCTION_NAME = require('../internals/function-name').CONFIGURABLE;
var inspectSource = require('../internals/inspect-source');
var InternalStateModule = require('../internals/internal-state');

var enforceInternalState = InternalStateModule.enforce;
var getInternalState = InternalStateModule.get;
var $String = String;
// eslint-disable-next-line es/no-object-defineproperty -- safe
var defineProperty = Object.defineProperty;
var stringSlice = uncurryThis(''.slice);
var replace = uncurryThis(''.replace);
var join = uncurryThis([].join);

var CONFIGURABLE_LENGTH = DESCRIPTORS && !fails(function () {
  return defineProperty(function () { /* empty */ }, 'length', { value: 8 }).length !== 8;
});

var TEMPLATE = String(String).split('String');

var makeBuiltIn = module.exports = function (value, name, options) {
  if (stringSlice($String(name), 0, 7) === 'Symbol(') {
    name = '[' + replace($String(name), /^Symbol\(([^)]*)\).*$/, '$1') + ']';
  }
  if (options && options.getter) name = 'get ' + name;
  if (options && options.setter) name = 'set ' + name;
  if (!hasOwn(value, 'name') || (CONFIGURABLE_FUNCTION_NAME && value.name !== name)) {
    if (DESCRIPTORS) defineProperty(value, 'name', { value: name, configurable: true });
    else value.name = name;
  }
  if (CONFIGURABLE_LENGTH && options && hasOwn(options, 'arity') && value.length !== options.arity) {
    defineProperty(value, 'length', { value: options.arity });
  }
  try {
    if (options && hasOwn(options, 'constructor') && options.constructor) {
      if (DESCRIPTORS) defineProperty(value, 'prototype', { writable: false });
    // in V8 ~ Chrome 53, prototypes of some methods, like `Array.prototype.values`, are non-writable
    } else if (value.prototype) value.prototype = undefined;
  } catch (error) { /* empty */ }
  var state = enforceInternalState(value);
  if (!hasOwn(state, 'source')) {
    state.source = join(TEMPLATE, typeof name == 'string' ? name : '');
  } return value;
};

// add fake Function#toString for correct work wrapped methods / constructors with methods like LoDash isNative
// eslint-disable-next-line no-extend-native -- required
Function.prototype.toString = makeBuiltIn(function toString() {
  return isCallable(this) && getInternalState(this).source || inspectSource(this);
}, 'toString');

},{"../internals/descriptors":39,"../internals/fails":49,"../internals/function-name":53,"../internals/function-uncurry-this":56,"../internals/has-own-property":62,"../internals/inspect-source":67,"../internals/internal-state":68,"../internals/is-callable":71}],87:[function(require,module,exports){
'use strict';
var ceil = Math.ceil;
var floor = Math.floor;

// `Math.trunc` method
// https://tc39.es/ecma262/#sec-math.trunc
// eslint-disable-next-line es/no-math-trunc -- safe
module.exports = Math.trunc || function trunc(x) {
  var n = +x;
  return (n > 0 ? floor : ceil)(n);
};

},{}],88:[function(require,module,exports){
'use strict';
var isRegExp = require('../internals/is-regexp');

var $TypeError = TypeError;

module.exports = function (it) {
  if (isRegExp(it)) {
    throw new $TypeError("The method doesn't accept regular expressions");
  } return it;
};

},{"../internals/is-regexp":78}],89:[function(require,module,exports){
'use strict';
var globalThis = require('../internals/global-this');

var globalIsFinite = globalThis.isFinite;

// `Number.isFinite` method
// https://tc39.es/ecma262/#sec-number.isfinite
// eslint-disable-next-line es/no-number-isfinite -- safe
module.exports = Number.isFinite || function isFinite(it) {
  return typeof it == 'number' && globalIsFinite(it);
};

},{"../internals/global-this":61}],90:[function(require,module,exports){
'use strict';
var DESCRIPTORS = require('../internals/descriptors');
var uncurryThis = require('../internals/function-uncurry-this');
var call = require('../internals/function-call');
var fails = require('../internals/fails');
var objectKeys = require('../internals/object-keys');
var getOwnPropertySymbolsModule = require('../internals/object-get-own-property-symbols');
var propertyIsEnumerableModule = require('../internals/object-property-is-enumerable');
var toObject = require('../internals/to-object');
var IndexedObject = require('../internals/indexed-object');

// eslint-disable-next-line es/no-object-assign -- safe
var $assign = Object.assign;
// eslint-disable-next-line es/no-object-defineproperty -- required for testing
var defineProperty = Object.defineProperty;
var concat = uncurryThis([].concat);

// `Object.assign` method
// https://tc39.es/ecma262/#sec-object.assign
module.exports = !$assign || fails(function () {
  // should have correct order of operations (Edge bug)
  if (DESCRIPTORS && $assign({ b: 1 }, $assign(defineProperty({}, 'a', {
    enumerable: true,
    get: function () {
      defineProperty(this, 'b', {
        value: 3,
        enumerable: false
      });
    }
  }), { b: 2 })).b !== 1) return true;
  // should work with symbols and should have deterministic property order (V8 bug)
  var A = {};
  var B = {};
  // eslint-disable-next-line es/no-symbol -- safe
  var symbol = Symbol('assign detection');
  var alphabet = 'abcdefghijklmnopqrst';
  A[symbol] = 7;
  // eslint-disable-next-line es/no-array-prototype-foreach -- safe
  alphabet.split('').forEach(function (chr) { B[chr] = chr; });
  return $assign({}, A)[symbol] !== 7 || objectKeys($assign({}, B)).join('') !== alphabet;
}) ? function assign(target, source) { // eslint-disable-line no-unused-vars -- required for `.length`
  var T = toObject(target);
  var argumentsLength = arguments.length;
  var index = 1;
  var getOwnPropertySymbols = getOwnPropertySymbolsModule.f;
  var propertyIsEnumerable = propertyIsEnumerableModule.f;
  while (argumentsLength > index) {
    var S = IndexedObject(arguments[index++]);
    var keys = getOwnPropertySymbols ? concat(objectKeys(S), getOwnPropertySymbols(S)) : objectKeys(S);
    var length = keys.length;
    var j = 0;
    var key;
    while (length > j) {
      key = keys[j++];
      if (!DESCRIPTORS || call(propertyIsEnumerable, S, key)) T[key] = S[key];
    }
  } return T;
} : $assign;

},{"../internals/descriptors":39,"../internals/fails":49,"../internals/function-call":52,"../internals/function-uncurry-this":56,"../internals/indexed-object":66,"../internals/object-get-own-property-symbols":96,"../internals/object-keys":100,"../internals/object-property-is-enumerable":101,"../internals/to-object":121}],91:[function(require,module,exports){
'use strict';
/* global ActiveXObject -- old IE, WSH */
var anObject = require('../internals/an-object');
var definePropertiesModule = require('../internals/object-define-properties');
var enumBugKeys = require('../internals/enum-bug-keys');
var hiddenKeys = require('../internals/hidden-keys');
var html = require('../internals/html');
var documentCreateElement = require('../internals/document-create-element');
var sharedKey = require('../internals/shared-key');

var GT = '>';
var LT = '<';
var PROTOTYPE = 'prototype';
var SCRIPT = 'script';
var IE_PROTO = sharedKey('IE_PROTO');

var EmptyConstructor = function () { /* empty */ };

var scriptTag = function (content) {
  return LT + SCRIPT + GT + content + LT + '/' + SCRIPT + GT;
};

// Create object with fake `null` prototype: use ActiveX Object with cleared prototype
var NullProtoObjectViaActiveX = function (activeXDocument) {
  activeXDocument.write(scriptTag(''));
  activeXDocument.close();
  var temp = activeXDocument.parentWindow.Object;
  // eslint-disable-next-line no-useless-assignment -- avoid memory leak
  activeXDocument = null;
  return temp;
};

// Create object with fake `null` prototype: use iframe Object with cleared prototype
var NullProtoObjectViaIFrame = function () {
  // Thrash, waste and sodomy: IE GC bug
  var iframe = documentCreateElement('iframe');
  var JS = 'java' + SCRIPT + ':';
  var iframeDocument;
  iframe.style.display = 'none';
  html.appendChild(iframe);
  // https://github.com/zloirock/core-js/issues/475
  iframe.src = String(JS);
  iframeDocument = iframe.contentWindow.document;
  iframeDocument.open();
  iframeDocument.write(scriptTag('document.F=Object'));
  iframeDocument.close();
  return iframeDocument.F;
};

// Check for document.domain and active x support
// No need to use active x approach when document.domain is not set
// see https://github.com/es-shims/es5-shim/issues/150
// variation of https://github.com/kitcambridge/es5-shim/commit/4f738ac066346
// avoid IE GC bug
var activeXDocument;
var NullProtoObject = function () {
  try {
    activeXDocument = new ActiveXObject('htmlfile');
  } catch (error) { /* ignore */ }
  NullProtoObject = typeof document != 'undefined'
    ? document.domain && activeXDocument
      ? NullProtoObjectViaActiveX(activeXDocument) // old IE
      : NullProtoObjectViaIFrame()
    : NullProtoObjectViaActiveX(activeXDocument); // WSH
  var length = enumBugKeys.length;
  while (length--) delete NullProtoObject[PROTOTYPE][enumBugKeys[length]];
  return NullProtoObject();
};

hiddenKeys[IE_PROTO] = true;

// `Object.create` method
// https://tc39.es/ecma262/#sec-object.create
// eslint-disable-next-line es/no-object-create -- safe
module.exports = Object.create || function create(O, Properties) {
  var result;
  if (O !== null) {
    EmptyConstructor[PROTOTYPE] = anObject(O);
    result = new EmptyConstructor();
    EmptyConstructor[PROTOTYPE] = null;
    // add "__proto__" for Object.getPrototypeOf polyfill
    result[IE_PROTO] = O;
  } else result = NullProtoObject();
  return Properties === undefined ? result : definePropertiesModule.f(result, Properties);
};

},{"../internals/an-object":18,"../internals/document-create-element":40,"../internals/enum-bug-keys":45,"../internals/hidden-keys":63,"../internals/html":64,"../internals/object-define-properties":92,"../internals/shared-key":109}],92:[function(require,module,exports){
'use strict';
var DESCRIPTORS = require('../internals/descriptors');
var V8_PROTOTYPE_DEFINE_BUG = require('../internals/v8-prototype-define-bug');
var definePropertyModule = require('../internals/object-define-property');
var anObject = require('../internals/an-object');
var toIndexedObject = require('../internals/to-indexed-object');
var objectKeys = require('../internals/object-keys');

// `Object.defineProperties` method
// https://tc39.es/ecma262/#sec-object.defineproperties
// eslint-disable-next-line es/no-object-defineproperties -- safe
exports.f = DESCRIPTORS && !V8_PROTOTYPE_DEFINE_BUG ? Object.defineProperties : function defineProperties(O, Properties) {
  anObject(O);
  var props = toIndexedObject(Properties);
  var keys = objectKeys(Properties);
  var length = keys.length;
  var index = 0;
  var key;
  while (length > index) definePropertyModule.f(O, key = keys[index++], props[key]);
  return O;
};

},{"../internals/an-object":18,"../internals/descriptors":39,"../internals/object-define-property":93,"../internals/object-keys":100,"../internals/to-indexed-object":118,"../internals/v8-prototype-define-bug":131}],93:[function(require,module,exports){
'use strict';
var DESCRIPTORS = require('../internals/descriptors');
var IE8_DOM_DEFINE = require('../internals/ie8-dom-define');
var V8_PROTOTYPE_DEFINE_BUG = require('../internals/v8-prototype-define-bug');
var anObject = require('../internals/an-object');
var toPropertyKey = require('../internals/to-property-key');

var $TypeError = TypeError;
// eslint-disable-next-line es/no-object-defineproperty -- safe
var $defineProperty = Object.defineProperty;
// eslint-disable-next-line es/no-object-getownpropertydescriptor -- safe
var $getOwnPropertyDescriptor = Object.getOwnPropertyDescriptor;
var ENUMERABLE = 'enumerable';
var CONFIGURABLE = 'configurable';
var WRITABLE = 'writable';

// `Object.defineProperty` method
// https://tc39.es/ecma262/#sec-object.defineproperty
exports.f = DESCRIPTORS ? V8_PROTOTYPE_DEFINE_BUG ? function defineProperty(O, P, Attributes) {
  anObject(O);
  P = toPropertyKey(P);
  anObject(Attributes);
  if (typeof O === 'function' && P === 'prototype' && 'value' in Attributes && WRITABLE in Attributes && !Attributes[WRITABLE]) {
    var current = $getOwnPropertyDescriptor(O, P);
    if (current && current[WRITABLE]) {
      O[P] = Attributes.value;
      Attributes = {
        configurable: CONFIGURABLE in Attributes ? Attributes[CONFIGURABLE] : current[CONFIGURABLE],
        enumerable: ENUMERABLE in Attributes ? Attributes[ENUMERABLE] : current[ENUMERABLE],
        writable: false
      };
    }
  } return $defineProperty(O, P, Attributes);
} : $defineProperty : function defineProperty(O, P, Attributes) {
  anObject(O);
  P = toPropertyKey(P);
  anObject(Attributes);
  if (IE8_DOM_DEFINE) try {
    return $defineProperty(O, P, Attributes);
  } catch (error) { /* empty */ }
  if ('get' in Attributes || 'set' in Attributes) throw new $TypeError('Accessors not supported');
  if ('value' in Attributes) O[P] = Attributes.value;
  return O;
};

},{"../internals/an-object":18,"../internals/descriptors":39,"../internals/ie8-dom-define":65,"../internals/to-property-key":123,"../internals/v8-prototype-define-bug":131}],94:[function(require,module,exports){
'use strict';
var DESCRIPTORS = require('../internals/descriptors');
var call = require('../internals/function-call');
var propertyIsEnumerableModule = require('../internals/object-property-is-enumerable');
var createPropertyDescriptor = require('../internals/create-property-descriptor');
var toIndexedObject = require('../internals/to-indexed-object');
var toPropertyKey = require('../internals/to-property-key');
var hasOwn = require('../internals/has-own-property');
var IE8_DOM_DEFINE = require('../internals/ie8-dom-define');

// eslint-disable-next-line es/no-object-getownpropertydescriptor -- safe
var $getOwnPropertyDescriptor = Object.getOwnPropertyDescriptor;

// `Object.getOwnPropertyDescriptor` method
// https://tc39.es/ecma262/#sec-object.getownpropertydescriptor
exports.f = DESCRIPTORS ? $getOwnPropertyDescriptor : function getOwnPropertyDescriptor(O, P) {
  O = toIndexedObject(O);
  P = toPropertyKey(P);
  if (IE8_DOM_DEFINE) try {
    return $getOwnPropertyDescriptor(O, P);
  } catch (error) { /* empty */ }
  if (hasOwn(O, P)) return createPropertyDescriptor(!call(propertyIsEnumerableModule.f, O, P), O[P]);
};

},{"../internals/create-property-descriptor":33,"../internals/descriptors":39,"../internals/function-call":52,"../internals/has-own-property":62,"../internals/ie8-dom-define":65,"../internals/object-property-is-enumerable":101,"../internals/to-indexed-object":118,"../internals/to-property-key":123}],95:[function(require,module,exports){
'use strict';
var internalObjectKeys = require('../internals/object-keys-internal');
var enumBugKeys = require('../internals/enum-bug-keys');

var hiddenKeys = enumBugKeys.concat('length', 'prototype');

// `Object.getOwnPropertyNames` method
// https://tc39.es/ecma262/#sec-object.getownpropertynames
// eslint-disable-next-line es/no-object-getownpropertynames -- safe
exports.f = Object.getOwnPropertyNames || function getOwnPropertyNames(O) {
  return internalObjectKeys(O, hiddenKeys);
};

},{"../internals/enum-bug-keys":45,"../internals/object-keys-internal":99}],96:[function(require,module,exports){
'use strict';
// eslint-disable-next-line es/no-object-getownpropertysymbols -- safe
exports.f = Object.getOwnPropertySymbols;

},{}],97:[function(require,module,exports){
'use strict';
var hasOwn = require('../internals/has-own-property');
var isCallable = require('../internals/is-callable');
var toObject = require('../internals/to-object');
var sharedKey = require('../internals/shared-key');
var CORRECT_PROTOTYPE_GETTER = require('../internals/correct-prototype-getter');

var IE_PROTO = sharedKey('IE_PROTO');
var $Object = Object;
var ObjectPrototype = $Object.prototype;

// `Object.getPrototypeOf` method
// https://tc39.es/ecma262/#sec-object.getprototypeof
// eslint-disable-next-line es/no-object-getprototypeof -- safe
module.exports = CORRECT_PROTOTYPE_GETTER ? $Object.getPrototypeOf : function (O) {
  var object = toObject(O);
  if (hasOwn(object, IE_PROTO)) return object[IE_PROTO];
  var constructor = object.constructor;
  if (isCallable(constructor) && object instanceof constructor) {
    return constructor.prototype;
  } return object instanceof $Object ? ObjectPrototype : null;
};

},{"../internals/correct-prototype-getter":30,"../internals/has-own-property":62,"../internals/is-callable":71,"../internals/shared-key":109,"../internals/to-object":121}],98:[function(require,module,exports){
'use strict';
var uncurryThis = require('../internals/function-uncurry-this');

module.exports = uncurryThis({}.isPrototypeOf);

},{"../internals/function-uncurry-this":56}],99:[function(require,module,exports){
'use strict';
var uncurryThis = require('../internals/function-uncurry-this');
var hasOwn = require('../internals/has-own-property');
var toIndexedObject = require('../internals/to-indexed-object');
var indexOf = require('../internals/array-includes').indexOf;
var hiddenKeys = require('../internals/hidden-keys');

var push = uncurryThis([].push);

module.exports = function (object, names) {
  var O = toIndexedObject(object);
  var i = 0;
  var result = [];
  var key;
  for (key in O) !hasOwn(hiddenKeys, key) && hasOwn(O, key) && push(result, key);
  // Don't enum bug & hidden keys
  while (names.length > i) if (hasOwn(O, key = names[i++])) {
    ~indexOf(result, key) || push(result, key);
  }
  return result;
};

},{"../internals/array-includes":20,"../internals/function-uncurry-this":56,"../internals/has-own-property":62,"../internals/hidden-keys":63,"../internals/to-indexed-object":118}],100:[function(require,module,exports){
'use strict';
var internalObjectKeys = require('../internals/object-keys-internal');
var enumBugKeys = require('../internals/enum-bug-keys');

// `Object.keys` method
// https://tc39.es/ecma262/#sec-object.keys
// eslint-disable-next-line es/no-object-keys -- safe
module.exports = Object.keys || function keys(O) {
  return internalObjectKeys(O, enumBugKeys);
};

},{"../internals/enum-bug-keys":45,"../internals/object-keys-internal":99}],101:[function(require,module,exports){
'use strict';
var $propertyIsEnumerable = {}.propertyIsEnumerable;
// eslint-disable-next-line es/no-object-getownpropertydescriptor -- safe
var getOwnPropertyDescriptor = Object.getOwnPropertyDescriptor;

// Nashorn ~ JDK8 bug
var NASHORN_BUG = getOwnPropertyDescriptor && !$propertyIsEnumerable.call({ 1: 2 }, 1);

// `Object.prototype.propertyIsEnumerable` method implementation
// https://tc39.es/ecma262/#sec-object.prototype.propertyisenumerable
exports.f = NASHORN_BUG ? function propertyIsEnumerable(V) {
  var descriptor = getOwnPropertyDescriptor(this, V);
  return !!descriptor && descriptor.enumerable;
} : $propertyIsEnumerable;

},{}],102:[function(require,module,exports){
'use strict';
/* eslint-disable no-proto -- safe */
var uncurryThisAccessor = require('../internals/function-uncurry-this-accessor');
var isObject = require('../internals/is-object');
var requireObjectCoercible = require('../internals/require-object-coercible');
var aPossiblePrototype = require('../internals/a-possible-prototype');

// `Object.setPrototypeOf` method
// https://tc39.es/ecma262/#sec-object.setprototypeof
// Works with __proto__ only. Old v8 can't work with null proto objects.
// eslint-disable-next-line es/no-object-setprototypeof -- safe
module.exports = Object.setPrototypeOf || ('__proto__' in {} ? function () {
  var CORRECT_SETTER = false;
  var test = {};
  var setter;
  try {
    setter = uncurryThisAccessor(Object.prototype, '__proto__', 'set');
    setter(test, []);
    CORRECT_SETTER = test instanceof Array;
  } catch (error) { /* empty */ }
  return function setPrototypeOf(O, proto) {
    requireObjectCoercible(O);
    aPossiblePrototype(proto);
    if (!isObject(O)) return O;
    if (CORRECT_SETTER) setter(O, proto);
    else O.__proto__ = proto;
    return O;
  };
}() : undefined);

},{"../internals/a-possible-prototype":15,"../internals/function-uncurry-this-accessor":54,"../internals/is-object":75,"../internals/require-object-coercible":106}],103:[function(require,module,exports){
'use strict';
var call = require('../internals/function-call');
var isCallable = require('../internals/is-callable');
var isObject = require('../internals/is-object');

var $TypeError = TypeError;

// `OrdinaryToPrimitive` abstract operation
// https://tc39.es/ecma262/#sec-ordinarytoprimitive
module.exports = function (input, pref) {
  var fn, val;
  if (pref === 'string' && isCallable(fn = input.toString) && !isObject(val = call(fn, input))) return val;
  if (isCallable(fn = input.valueOf) && !isObject(val = call(fn, input))) return val;
  if (pref !== 'string' && isCallable(fn = input.toString) && !isObject(val = call(fn, input))) return val;
  throw new $TypeError("Can't convert object to primitive value");
};

},{"../internals/function-call":52,"../internals/is-callable":71,"../internals/is-object":75}],104:[function(require,module,exports){
'use strict';
var getBuiltIn = require('../internals/get-built-in');
var uncurryThis = require('../internals/function-uncurry-this');
var getOwnPropertyNamesModule = require('../internals/object-get-own-property-names');
var getOwnPropertySymbolsModule = require('../internals/object-get-own-property-symbols');
var anObject = require('../internals/an-object');

var concat = uncurryThis([].concat);

// all object keys, includes non-enumerable and symbols
module.exports = getBuiltIn('Reflect', 'ownKeys') || function ownKeys(it) {
  var keys = getOwnPropertyNamesModule.f(anObject(it));
  var getOwnPropertySymbols = getOwnPropertySymbolsModule.f;
  return getOwnPropertySymbols ? concat(keys, getOwnPropertySymbols(it)) : keys;
};

},{"../internals/an-object":18,"../internals/function-uncurry-this":56,"../internals/get-built-in":57,"../internals/object-get-own-property-names":95,"../internals/object-get-own-property-symbols":96}],105:[function(require,module,exports){
'use strict';
var globalThis = require('../internals/global-this');

module.exports = globalThis;

},{"../internals/global-this":61}],106:[function(require,module,exports){
'use strict';
var isNullOrUndefined = require('../internals/is-null-or-undefined');

var $TypeError = TypeError;

// `RequireObjectCoercible` abstract operation
// https://tc39.es/ecma262/#sec-requireobjectcoercible
module.exports = function (it) {
  if (isNullOrUndefined(it)) throw new $TypeError("Can't call method on " + it);
  return it;
};

},{"../internals/is-null-or-undefined":74}],107:[function(require,module,exports){
'use strict';
var globalThis = require('../internals/global-this');
var DESCRIPTORS = require('../internals/descriptors');

// eslint-disable-next-line es/no-object-getownpropertydescriptor -- safe
var getOwnPropertyDescriptor = Object.getOwnPropertyDescriptor;

// Avoid NodeJS experimental warning
module.exports = function (name) {
  if (!DESCRIPTORS) return globalThis[name];
  var descriptor = getOwnPropertyDescriptor(globalThis, name);
  return descriptor && descriptor.value;
};

},{"../internals/descriptors":39,"../internals/global-this":61}],108:[function(require,module,exports){
'use strict';
var defineProperty = require('../internals/object-define-property').f;
var hasOwn = require('../internals/has-own-property');
var wellKnownSymbol = require('../internals/well-known-symbol');

var TO_STRING_TAG = wellKnownSymbol('toStringTag');

module.exports = function (target, TAG, STATIC) {
  if (target && !STATIC) target = target.prototype;
  if (target && !hasOwn(target, TO_STRING_TAG)) {
    defineProperty(target, TO_STRING_TAG, { configurable: true, value: TAG });
  }
};

},{"../internals/has-own-property":62,"../internals/object-define-property":93,"../internals/well-known-symbol":134}],109:[function(require,module,exports){
'use strict';
var shared = require('../internals/shared');
var uid = require('../internals/uid');

var keys = shared('keys');

module.exports = function (key) {
  return keys[key] || (keys[key] = uid(key));
};

},{"../internals/shared":111,"../internals/uid":127}],110:[function(require,module,exports){
'use strict';
var IS_PURE = require('../internals/is-pure');
var globalThis = require('../internals/global-this');
var defineGlobalProperty = require('../internals/define-global-property');

var SHARED = '__core-js_shared__';
var store = module.exports = globalThis[SHARED] || defineGlobalProperty(SHARED, {});

(store.versions || (store.versions = [])).push({
  version: '3.51.0',
  mode: IS_PURE ? 'pure' : 'global',
  copyright: '© 2013–2025 Denis Pushkarev (zloirock.ru), 2025–2026 CoreJS Company (core-js.io). All rights reserved.',
  license: 'https://github.com/zloirock/core-js/blob/v3.51.0/LICENSE',
  source: 'https://github.com/zloirock/core-js'
});

},{"../internals/define-global-property":38,"../internals/global-this":61,"../internals/is-pure":77}],111:[function(require,module,exports){
'use strict';
var store = require('../internals/shared-store');
// eslint-disable-next-line es/no-object-create -- safe
var create = Object.create || Object;

module.exports = function (key, value) {
  return store[key] || (store[key] = value || create(null));
};

},{"../internals/shared-store":110}],112:[function(require,module,exports){
'use strict';
var uncurryThis = require('../internals/function-uncurry-this');
var toIntegerOrInfinity = require('../internals/to-integer-or-infinity');
var toString = require('../internals/to-string');
var requireObjectCoercible = require('../internals/require-object-coercible');

var charAt = uncurryThis(''.charAt);
var charCodeAt = uncurryThis(''.charCodeAt);
var stringSlice = uncurryThis(''.slice);

var createMethod = function (CONVERT_TO_STRING) {
  return function ($this, pos) {
    var S = toString(requireObjectCoercible($this));
    var position = toIntegerOrInfinity(pos);
    var size = S.length;
    var first, second;
    if (position < 0 || position >= size) return CONVERT_TO_STRING ? '' : undefined;
    first = charCodeAt(S, position);
    return first < 0xD800 || first > 0xDBFF || position + 1 === size
      || (second = charCodeAt(S, position + 1)) < 0xDC00 || second > 0xDFFF
        ? CONVERT_TO_STRING
          ? charAt(S, position)
          : first
        : CONVERT_TO_STRING
          ? stringSlice(S, position, position + 2)
          : (first - 0xD800 << 10) + (second - 0xDC00) + 0x10000;
  };
};

module.exports = {
  // `String.prototype.codePointAt` method
  // https://tc39.es/ecma262/#sec-string.prototype.codepointat
  codeAt: createMethod(false),
  // `String.prototype.at` method
  // https://github.com/mathiasbynens/String.prototype.at
  charAt: createMethod(true)
};

},{"../internals/function-uncurry-this":56,"../internals/require-object-coercible":106,"../internals/to-integer-or-infinity":119,"../internals/to-string":125}],113:[function(require,module,exports){
'use strict';
// https://github.com/zloirock/core-js/issues/280
var userAgent = require('../internals/environment-user-agent');

module.exports = /Version\/10(?:\.\d+){1,2}(?: [\w./]+)?(?: Mobile\/\w+)? Safari\//.test(userAgent);

},{"../internals/environment-user-agent":46}],114:[function(require,module,exports){
'use strict';
var uncurryThis = require('../internals/function-uncurry-this');
var toLength = require('../internals/to-length');
var toString = require('../internals/to-string');
var $repeat = require('../internals/string-repeat');
var requireObjectCoercible = require('../internals/require-object-coercible');

var repeat = uncurryThis($repeat);
var stringSlice = uncurryThis(''.slice);
var ceil = Math.ceil;

// `String.prototype.{ padStart, padEnd }` methods implementation
var createMethod = function (IS_END) {
  return function ($this, maxLength, fillString) {
    var S = toString(requireObjectCoercible($this));
    var intMaxLength = toLength(maxLength);
    var stringLength = S.length;
    if (intMaxLength <= stringLength) return S;
    var fillStr = fillString === undefined ? ' ' : toString(fillString);
    var fillLen, stringFiller;
    if (fillStr === '') return S;
    fillLen = intMaxLength - stringLength;
    stringFiller = repeat(fillStr, ceil(fillLen / fillStr.length));
    if (stringFiller.length > fillLen) stringFiller = stringSlice(stringFiller, 0, fillLen);
    return IS_END ? S + stringFiller : stringFiller + S;
  };
};

module.exports = {
  // `String.prototype.padStart` method
  // https://tc39.es/ecma262/#sec-string.prototype.padstart
  start: createMethod(false),
  // `String.prototype.padEnd` method
  // https://tc39.es/ecma262/#sec-string.prototype.padend
  end: createMethod(true)
};

},{"../internals/function-uncurry-this":56,"../internals/require-object-coercible":106,"../internals/string-repeat":115,"../internals/to-length":120,"../internals/to-string":125}],115:[function(require,module,exports){
'use strict';
var toIntegerOrInfinity = require('../internals/to-integer-or-infinity');
var toString = require('../internals/to-string');
var requireObjectCoercible = require('../internals/require-object-coercible');

var $RangeError = RangeError;
var floor = Math.floor;

// `String.prototype.repeat` method implementation
// https://tc39.es/ecma262/#sec-string.prototype.repeat
module.exports = function repeat(count) {
  var str = toString(requireObjectCoercible(this));
  var result = '';
  var n = toIntegerOrInfinity(count);
  if (n < 0 || n === Infinity) throw new $RangeError('Wrong number of repetitions');
  for (;n > 0; (n = floor(n / 2)) && (str += str)) if (n % 2) result += str;
  return result;
};

},{"../internals/require-object-coercible":106,"../internals/to-integer-or-infinity":119,"../internals/to-string":125}],116:[function(require,module,exports){
'use strict';
/* eslint-disable es/no-symbol -- required for testing */
var V8_VERSION = require('../internals/environment-v8-version');
var fails = require('../internals/fails');
var globalThis = require('../internals/global-this');

var $String = globalThis.String;

// eslint-disable-next-line es/no-object-getownpropertysymbols -- required for testing
module.exports = !!Object.getOwnPropertySymbols && !fails(function () {
  var symbol = Symbol('symbol detection');
  // Chrome 38 Symbol has incorrect toString conversion
  // `get-own-property-symbols` polyfill symbols converted to object are not Symbol instances
  // nb: Do not call `String` directly to avoid this being optimized out to `symbol+''` which will,
  // of course, fail.
  return !$String(symbol) || !(Object(symbol) instanceof Symbol) ||
    // Chrome 38-40 symbols are not inherited from DOM collections prototypes to instances
    !Symbol.sham && V8_VERSION && V8_VERSION < 41;
});

},{"../internals/environment-v8-version":47,"../internals/fails":49,"../internals/global-this":61}],117:[function(require,module,exports){
'use strict';
var toIntegerOrInfinity = require('../internals/to-integer-or-infinity');

var max = Math.max;
var min = Math.min;

// Helper for a popular repeating case of the spec:
// Let integer be ? ToInteger(index).
// If integer < 0, let result be max((length + integer), 0); else let result be min(integer, length).
module.exports = function (index, length) {
  var integer = toIntegerOrInfinity(index);
  return integer < 0 ? max(integer + length, 0) : min(integer, length);
};

},{"../internals/to-integer-or-infinity":119}],118:[function(require,module,exports){
'use strict';
// toObject with fallback for non-array-like ES3 strings
var IndexedObject = require('../internals/indexed-object');
var requireObjectCoercible = require('../internals/require-object-coercible');

module.exports = function (it) {
  return IndexedObject(requireObjectCoercible(it));
};

},{"../internals/indexed-object":66,"../internals/require-object-coercible":106}],119:[function(require,module,exports){
'use strict';
var trunc = require('../internals/math-trunc');

// `ToIntegerOrInfinity` abstract operation
// https://tc39.es/ecma262/#sec-tointegerorinfinity
module.exports = function (argument) {
  var number = +argument;
  // eslint-disable-next-line no-self-compare -- NaN check
  return number !== number || number === 0 ? 0 : trunc(number);
};

},{"../internals/math-trunc":87}],120:[function(require,module,exports){
'use strict';
var toIntegerOrInfinity = require('../internals/to-integer-or-infinity');

var min = Math.min;

// `ToLength` abstract operation
// https://tc39.es/ecma262/#sec-tolength
module.exports = function (argument) {
  var len = toIntegerOrInfinity(argument);
  return len > 0 ? min(len, 0x1FFFFFFFFFFFFF) : 0; // 2 ** 53 - 1 == 9007199254740991
};

},{"../internals/to-integer-or-infinity":119}],121:[function(require,module,exports){
'use strict';
var requireObjectCoercible = require('../internals/require-object-coercible');

var $Object = Object;

// `ToObject` abstract operation
// https://tc39.es/ecma262/#sec-toobject
module.exports = function (argument) {
  return $Object(requireObjectCoercible(argument));
};

},{"../internals/require-object-coercible":106}],122:[function(require,module,exports){
'use strict';
var call = require('../internals/function-call');
var isObject = require('../internals/is-object');
var isSymbol = require('../internals/is-symbol');
var getMethod = require('../internals/get-method');
var ordinaryToPrimitive = require('../internals/ordinary-to-primitive');
var wellKnownSymbol = require('../internals/well-known-symbol');

var $TypeError = TypeError;
var TO_PRIMITIVE = wellKnownSymbol('toPrimitive');

// `ToPrimitive` abstract operation
// https://tc39.es/ecma262/#sec-toprimitive
module.exports = function (input, pref) {
  if (!isObject(input) || isSymbol(input)) return input;
  var exoticToPrim = getMethod(input, TO_PRIMITIVE);
  var result;
  if (exoticToPrim) {
    if (pref === undefined) pref = 'default';
    result = call(exoticToPrim, input, pref);
    if (!isObject(result) || isSymbol(result)) return result;
    throw new $TypeError("Can't convert object to primitive value");
  }
  if (pref === undefined) pref = 'number';
  return ordinaryToPrimitive(input, pref);
};

},{"../internals/function-call":52,"../internals/get-method":60,"../internals/is-object":75,"../internals/is-symbol":79,"../internals/ordinary-to-primitive":103,"../internals/well-known-symbol":134}],123:[function(require,module,exports){
'use strict';
var toPrimitive = require('../internals/to-primitive');
var isSymbol = require('../internals/is-symbol');

// `ToPropertyKey` abstract operation
// https://tc39.es/ecma262/#sec-topropertykey
module.exports = function (argument) {
  var key = toPrimitive(argument, 'string');
  return isSymbol(key) ? key : key + '';
};

},{"../internals/is-symbol":79,"../internals/to-primitive":122}],124:[function(require,module,exports){
'use strict';
var wellKnownSymbol = require('../internals/well-known-symbol');

var TO_STRING_TAG = wellKnownSymbol('toStringTag');
var test = {};
// eslint-disable-next-line unicorn/no-immediate-mutation -- ES3 syntax limitation
test[TO_STRING_TAG] = 'z';

module.exports = String(test) === '[object z]';

},{"../internals/well-known-symbol":134}],125:[function(require,module,exports){
'use strict';
var classof = require('../internals/classof');

var $String = String;

module.exports = function (argument) {
  if (classof(argument) === 'Symbol') throw new TypeError('Cannot convert a Symbol value to a string');
  return $String(argument);
};

},{"../internals/classof":27}],126:[function(require,module,exports){
'use strict';
var $String = String;

module.exports = function (argument) {
  try {
    return $String(argument);
  } catch (error) {
    return 'Object';
  }
};

},{}],127:[function(require,module,exports){
'use strict';
var uncurryThis = require('../internals/function-uncurry-this');

var id = 0;
var postfix = Math.random();
var toString = uncurryThis(1.1.toString);

module.exports = function (key) {
  return 'Symbol(' + (key === undefined ? '' : key) + ')_' + toString(++id + postfix, 36);
};

},{"../internals/function-uncurry-this":56}],128:[function(require,module,exports){
'use strict';
var fails = require('../internals/fails');
var wellKnownSymbol = require('../internals/well-known-symbol');
var DESCRIPTORS = require('../internals/descriptors');
var IS_PURE = require('../internals/is-pure');

var ITERATOR = wellKnownSymbol('iterator');

module.exports = !fails(function () {
  // eslint-disable-next-line unicorn/relative-url-style -- required for testing
  var url = new URL('b?a=1&b=2&c=3', 'https://a');
  var params = url.searchParams;
  var params2 = new URLSearchParams('a=1&a=2&b=3');
  var result = '';
  url.pathname = 'c%20d';
  params.forEach(function (value, key) {
    params['delete']('b');
    result += key + value;
  });
  params2['delete']('a', 2);
  // `undefined` case is a Chromium 117 bug
  // https://bugs.chromium.org/p/v8/issues/detail?id=14222
  params2['delete']('b', undefined);
  return (IS_PURE && (!url.toJSON || !params2.has('a', 1) || params2.has('a', 2) || !params2.has('a', undefined) || params2.has('b')))
    || (!params.size && (IS_PURE || !DESCRIPTORS))
    || !params.sort
    || url.href !== 'https://a/c%20d?a=1&c=3'
    || params.get('c') !== '3'
    || String(new URLSearchParams('?a=1')) !== 'a=1'
    || !params[ITERATOR]
    // throws in Edge
    || new URL('https://a@b').username !== 'a'
    || new URLSearchParams(new URLSearchParams('a=b')).get('a') !== 'b'
    // not punycoded in Edge
    || new URL('https://тест').host !== 'xn--e1aybc'
    // not escaped in Chrome 62-
    || new URL('https://a#б').hash !== '#%D0%B1'
    // fails in Chrome 66-
    || result !== 'a1c3'
    // throws in Safari
    || new URL('https://x', undefined).host !== 'x';
});

},{"../internals/descriptors":39,"../internals/fails":49,"../internals/is-pure":77,"../internals/well-known-symbol":134}],129:[function(require,module,exports){
'use strict';
// TODO: in core-js@4, move /modules/ dependencies to public entries for better optimization by tools like `preset-env`
require('../modules/es.string.from-code-point');
var getBuiltIn = require('../internals/get-built-in');
var uncurryThis = require('../internals/function-uncurry-this');

var fromCharCode = String.fromCharCode;
var fromCodePoint = getBuiltIn('String', 'fromCodePoint');
var $encodeURIComponent = encodeURIComponent;
var $parseInt = parseInt;
var charAt = uncurryThis(''.charAt);
var push = uncurryThis([].push);
var replace = uncurryThis(''.replace);
var stringSlice = uncurryThis(''.slice);
var exec = uncurryThis(/./.exec);

var FALLBACK_REPLACER = '\uFFFD';
var VALID_HEX = /^[0-9a-f]+$/i;
// a surrogate pair is matched first, so a one-unit match is always a lone surrogate
var SURROGATE = /[\uD800-\uDBFF][\uDC00-\uDFFF]|[\uD800-\uDFFF]/g;

var parseHexOctet = function (string, start) {
  var substr = stringSlice(string, start, start + 2);
  if (!exec(VALID_HEX, substr)) return NaN;

  return $parseInt(substr, 16);
};

var getLeadingOnes = function (octet) {
  var count = 0;
  for (var mask = 0x80; mask > 0 && (octet & mask) !== 0; mask >>= 1) {
    count++;
  }
  return count;
};

var utf8Decode = function (octets) {
  var codePoint = null;
  var length = octets.length;

  switch (length) {
    case 1:
      codePoint = octets[0];
      break;
    case 2:
      codePoint = (octets[0] & 0x1F) << 6 | (octets[1] & 0x3F);
      break;
    case 3:
      codePoint = (octets[0] & 0x0F) << 12 | (octets[1] & 0x3F) << 6 | (octets[2] & 0x3F);
      break;
    case 4:
      codePoint = (octets[0] & 0x07) << 18 | (octets[1] & 0x3F) << 12 | (octets[2] & 0x3F) << 6 | (octets[3] & 0x3F);
      break;
  }

  // reject surrogates, overlong encodings, and out-of-range codepoints
  if (codePoint === null
    || codePoint > 0x10FFFF
    || (codePoint >= 0xD800 && codePoint <= 0xDFFF)
    || codePoint < (length > 3 ? 0x10000 : length > 2 ? 0x800 : length > 1 ? 0x80 : 0)
  ) return null;

  return codePoint;
};

var replaceLoneSurrogate = function (chunk) {
  return chunk.length === 2 ? chunk : FALLBACK_REPLACER;
};

// https://url.spec.whatwg.org/#percent-decode
/* eslint-disable max-depth -- ok */
var decode = function (input) {
  var length = input.length;
  var result = '';
  var i = 0;

  while (i < length) {
    var decodedChar = charAt(input, i);

    if (decodedChar === '%') {
      if (charAt(input, i + 1) === '%' || i + 3 > length) {
        result += '%';
        i++;
        continue;
      }

      var octet = parseHexOctet(input, i + 1);

      // eslint-disable-next-line no-self-compare -- NaN check
      if (octet !== octet) {
        result += decodedChar;
        i++;
        continue;
      }

      i += 2;
      var byteSequenceLength = getLeadingOnes(octet);

      if (byteSequenceLength === 0) {
        decodedChar = fromCharCode(octet);
      } else {
        if (byteSequenceLength === 1 || byteSequenceLength > 4) {
          result += FALLBACK_REPLACER;
          i++;
          continue;
        }

        var octets = [octet];
        var sequenceIndex = 1;

        while (sequenceIndex < byteSequenceLength) {
          i++;
          if (i + 3 > length || charAt(input, i) !== '%') break;

          var nextByte = parseHexOctet(input, i + 1);

          // eslint-disable-next-line no-self-compare -- NaN check
          if (nextByte !== nextByte || nextByte > 191 || nextByte < 128) break;

          // https://encoding.spec.whatwg.org/#utf-8-decoder - position-specific byte ranges
          if (sequenceIndex === 1) {
            if (octet === 0xE0 && nextByte < 0xA0) break;
            if (octet === 0xED && nextByte > 0x9F) break;
            if (octet === 0xF0 && nextByte < 0x90) break;
            if (octet === 0xF4 && nextByte > 0x8F) break;
          }

          push(octets, nextByte);
          i += 2;
          sequenceIndex++;
        }

        if (octets.length !== byteSequenceLength) {
          result += FALLBACK_REPLACER;
          continue;
        }

        var codePoint = utf8Decode(octets);
        if (codePoint === null) {
          for (var replacement = 0; replacement < byteSequenceLength; replacement++) result += FALLBACK_REPLACER;
          i++;
          continue;
        } else {
          decodedChar = fromCodePoint(codePoint);
        }
      }
    }

    result += decodedChar;
    i++;
  }

  return result;
};
/* eslint-enable max-depth -- ok */

// https://url.spec.whatwg.org/#string-percent-encode-after-encoding
// a lone surrogate is the only input `encodeURIComponent` throws on, and the UTF-8
// encoder replaces it - so the throw selects the slow path instead of a per-call scan
var encode = function (input) {
  try {
    return $encodeURIComponent(input);
  } catch (error) {
    return $encodeURIComponent(replace(input, SURROGATE, replaceLoneSurrogate));
  }
};

module.exports = {
  decode: decode,
  encode: encode
};

},{"../internals/function-uncurry-this":56,"../internals/get-built-in":57,"../modules/es.string.from-code-point":140}],130:[function(require,module,exports){
'use strict';
/* eslint-disable es/no-symbol -- required for testing */
var NATIVE_SYMBOL = require('../internals/symbol-constructor-detection');

module.exports = NATIVE_SYMBOL &&
  !Symbol.sham &&
  typeof Symbol.iterator == 'symbol';

},{"../internals/symbol-constructor-detection":116}],131:[function(require,module,exports){
'use strict';
var DESCRIPTORS = require('../internals/descriptors');
var fails = require('../internals/fails');

// V8 ~ Chrome 36-
// https://bugs.chromium.org/p/v8/issues/detail?id=3334
module.exports = DESCRIPTORS && fails(function () {
  // eslint-disable-next-line es/no-object-defineproperty -- required for testing
  return Object.defineProperty(function () { /* empty */ }, 'prototype', {
    value: 42,
    writable: false
  }).prototype !== 42;
});

},{"../internals/descriptors":39,"../internals/fails":49}],132:[function(require,module,exports){
'use strict';
var $TypeError = TypeError;

module.exports = function (passed, required) {
  if (passed < required) throw new $TypeError('Not enough arguments');
  return passed;
};

},{}],133:[function(require,module,exports){
'use strict';
var globalThis = require('../internals/global-this');
var isCallable = require('../internals/is-callable');

var WeakMap = globalThis.WeakMap;

module.exports = isCallable(WeakMap) && /native code/.test(String(WeakMap));

},{"../internals/global-this":61,"../internals/is-callable":71}],134:[function(require,module,exports){
'use strict';
var globalThis = require('../internals/global-this');
var shared = require('../internals/shared');
var hasOwn = require('../internals/has-own-property');
var uid = require('../internals/uid');
var NATIVE_SYMBOL = require('../internals/symbol-constructor-detection');
var USE_SYMBOL_AS_UID = require('../internals/use-symbol-as-uid');

var Symbol = globalThis.Symbol;
var WellKnownSymbolsStore = shared('wks');
var createWellKnownSymbol = USE_SYMBOL_AS_UID ? Symbol['for'] || Symbol : Symbol && Symbol.withoutSetter || uid;

module.exports = function (name) {
  if (!hasOwn(WellKnownSymbolsStore, name)) {
    WellKnownSymbolsStore[name] = NATIVE_SYMBOL && hasOwn(Symbol, name)
      ? Symbol[name]
      : createWellKnownSymbol('Symbol.' + name);
  } return WellKnownSymbolsStore[name];
};

},{"../internals/global-this":61,"../internals/has-own-property":62,"../internals/shared":111,"../internals/symbol-constructor-detection":116,"../internals/uid":127,"../internals/use-symbol-as-uid":130}],135:[function(require,module,exports){
'use strict';
var $ = require('../internals/export');
var from = require('../internals/array-from');
var checkCorrectnessOfIteration = require('../internals/check-correctness-of-iteration');

var INCORRECT_ITERATION = !checkCorrectnessOfIteration(function (iterable) {
  // eslint-disable-next-line es/no-array-from -- required for testing
  Array.from(iterable);
});

// `Array.from` method
// https://tc39.es/ecma262/#sec-array.from
$({ target: 'Array', stat: true, forced: INCORRECT_ITERATION }, {
  from: from
});

},{"../internals/array-from":19,"../internals/check-correctness-of-iteration":25,"../internals/export":48}],136:[function(require,module,exports){
'use strict';
var $ = require('../internals/export');
var $includes = require('../internals/array-includes').includes;
var fails = require('../internals/fails');
var addToUnscopables = require('../internals/add-to-unscopables');

// FF99+ bug
var BROKEN_ON_SPARSE = fails(function () {
  // eslint-disable-next-line es/no-array-prototype-includes -- detection
  return !Array(1).includes();
});

// Safari 26.4- bug
var BROKEN_ON_SPARSE_WITH_FROM_INDEX = fails(function () {
  // eslint-disable-next-line no-sparse-arrays, es/no-array-prototype-includes -- detection
  return [, 1].includes(undefined, 1);
});

// `Array.prototype.includes` method
// https://tc39.es/ecma262/#sec-array.prototype.includes
$({ target: 'Array', proto: true, forced: BROKEN_ON_SPARSE || BROKEN_ON_SPARSE_WITH_FROM_INDEX }, {
  includes: function includes(el /* , fromIndex = 0 */) {
    return $includes(this, el, arguments.length > 1 ? arguments[1] : undefined);
  }
});

// https://tc39.es/ecma262/#sec-array.prototype-@@unscopables
addToUnscopables('includes');

},{"../internals/add-to-unscopables":16,"../internals/array-includes":20,"../internals/export":48,"../internals/fails":49}],137:[function(require,module,exports){
'use strict';
var toIndexedObject = require('../internals/to-indexed-object');
var addToUnscopables = require('../internals/add-to-unscopables');
var Iterators = require('../internals/iterators');
var InternalStateModule = require('../internals/internal-state');
var defineProperty = require('../internals/object-define-property').f;
var defineIterator = require('../internals/iterator-define');
var createIterResultObject = require('../internals/create-iter-result-object');
var IS_PURE = require('../internals/is-pure');
var DESCRIPTORS = require('../internals/descriptors');

var ARRAY_ITERATOR = 'Array Iterator';
var setInternalState = InternalStateModule.set;
var getInternalState = InternalStateModule.getterFor(ARRAY_ITERATOR);

// `Array.prototype.entries` method
// https://tc39.es/ecma262/#sec-array.prototype.entries
// `Array.prototype.keys` method
// https://tc39.es/ecma262/#sec-array.prototype.keys
// `Array.prototype.values` method
// https://tc39.es/ecma262/#sec-array.prototype.values
// `Array.prototype[@@iterator]` method
// https://tc39.es/ecma262/#sec-array.prototype-@@iterator
// `CreateArrayIterator` internal method
// https://tc39.es/ecma262/#sec-createarrayiterator
module.exports = defineIterator(Array, 'Array', function (iterated, kind) {
  setInternalState(this, {
    type: ARRAY_ITERATOR,
    target: toIndexedObject(iterated), // target
    index: 0,                          // next index
    kind: kind                         // kind
  });
// `%ArrayIteratorPrototype%.next` method
// https://tc39.es/ecma262/#sec-%arrayiteratorprototype%.next
}, function () {
  var state = getInternalState(this);
  var target = state.target;
  var index = state.index++;
  if (!target || index >= target.length) {
    state.target = null;
    return createIterResultObject(undefined, true);
  }
  switch (state.kind) {
    case 'keys': return createIterResultObject(index, false);
    case 'values': return createIterResultObject(target[index], false);
  } return createIterResultObject([index, target[index]], false);
}, 'values');

// argumentsList[@@iterator] is %ArrayProto_values%
// https://tc39.es/ecma262/#sec-createunmappedargumentsobject
// https://tc39.es/ecma262/#sec-createmappedargumentsobject
var values = Iterators.Arguments = Iterators.Array;

// https://tc39.es/ecma262/#sec-array.prototype-@@unscopables
addToUnscopables('keys');
addToUnscopables('values');
addToUnscopables('entries');

// V8 ~ Chrome 45- bug
if (!IS_PURE && DESCRIPTORS && values.name !== 'values') try {
  defineProperty(values, 'name', { value: 'values' });
} catch (error) { /* empty */ }

},{"../internals/add-to-unscopables":16,"../internals/create-iter-result-object":31,"../internals/descriptors":39,"../internals/internal-state":68,"../internals/is-pure":77,"../internals/iterator-define":82,"../internals/iterators":84,"../internals/object-define-property":93,"../internals/to-indexed-object":118}],138:[function(require,module,exports){
'use strict';
var $ = require('../internals/export');
var numberIsFinite = require('../internals/number-is-finite');

// `Number.isFinite` method
// https://tc39.es/ecma262/#sec-number.isfinite
$({ target: 'Number', stat: true }, { isFinite: numberIsFinite });

},{"../internals/export":48,"../internals/number-is-finite":89}],139:[function(require,module,exports){
'use strict';
var $ = require('../internals/export');
var assign = require('../internals/object-assign');

// `Object.assign` method
// https://tc39.es/ecma262/#sec-object.assign
// eslint-disable-next-line es/no-object-assign -- required for testing
$({ target: 'Object', stat: true, arity: 2, forced: Object.assign !== assign }, {
  assign: assign
});

},{"../internals/export":48,"../internals/object-assign":90}],140:[function(require,module,exports){
'use strict';
var $ = require('../internals/export');
var uncurryThis = require('../internals/function-uncurry-this');
var toAbsoluteIndex = require('../internals/to-absolute-index');

var $RangeError = RangeError;
var fromCharCode = String.fromCharCode;
// eslint-disable-next-line es/no-string-fromcodepoint -- required for testing
var $fromCodePoint = String.fromCodePoint;
var join = uncurryThis([].join);

// length should be 1, old FF problem
var INCORRECT_LENGTH = !!$fromCodePoint && $fromCodePoint.length !== 1;

// `String.fromCodePoint` method
// https://tc39.es/ecma262/#sec-string.fromcodepoint
$({ target: 'String', stat: true, arity: 1, forced: INCORRECT_LENGTH }, {
  // eslint-disable-next-line no-unused-vars -- required for `.length`
  fromCodePoint: function fromCodePoint(x) {
    var elements = [];
    var length = arguments.length;
    var i = 0;
    var code;
    while (length > i) {
      code = +arguments[i];
      if (toAbsoluteIndex(code, 0x10FFFF) !== code) throw new $RangeError(code + ' is not a valid code point');
      elements[i++] = code < 0x10000
        ? fromCharCode(code)
        : fromCharCode(((code -= 0x10000) >> 10) + 0xD800, code % 0x400 + 0xDC00);
    } return join(elements, '');
  }
});

},{"../internals/export":48,"../internals/function-uncurry-this":56,"../internals/to-absolute-index":117}],141:[function(require,module,exports){
'use strict';
var charAt = require('../internals/string-multibyte').charAt;
var toString = require('../internals/to-string');
var InternalStateModule = require('../internals/internal-state');
var defineIterator = require('../internals/iterator-define');
var createIterResultObject = require('../internals/create-iter-result-object');

var STRING_ITERATOR = 'String Iterator';
var setInternalState = InternalStateModule.set;
var getInternalState = InternalStateModule.getterFor(STRING_ITERATOR);

// `String.prototype[@@iterator]` method
// https://tc39.es/ecma262/#sec-string.prototype-@@iterator
defineIterator(String, 'String', function (iterated) {
  setInternalState(this, {
    type: STRING_ITERATOR,
    string: toString(iterated),
    index: 0
  });
// `%StringIteratorPrototype%.next` method
// https://tc39.es/ecma262/#sec-%stringiteratorprototype%.next
}, function next() {
  var state = getInternalState(this);
  var string = state.string;
  var index = state.index;
  var point;
  if (index >= string.length) return createIterResultObject(undefined, true);
  point = charAt(string, index);
  state.index += point.length;
  return createIterResultObject(point, false);
});

},{"../internals/create-iter-result-object":31,"../internals/internal-state":68,"../internals/iterator-define":82,"../internals/string-multibyte":112,"../internals/to-string":125}],142:[function(require,module,exports){
'use strict';
var $ = require('../internals/export');
var $padStart = require('../internals/string-pad').start;
var WEBKIT_BUG = require('../internals/string-pad-webkit-bug');

// `String.prototype.padStart` method
// https://tc39.es/ecma262/#sec-string.prototype.padstart
$({ target: 'String', proto: true, forced: WEBKIT_BUG }, {
  padStart: function padStart(maxLength /* , fillString = ' ' */) {
    return $padStart(this, maxLength, arguments.length > 1 ? arguments[1] : undefined);
  }
});

},{"../internals/export":48,"../internals/string-pad":114,"../internals/string-pad-webkit-bug":113}],143:[function(require,module,exports){
'use strict';
var $ = require('../internals/export');
var uncurryThis = require('../internals/function-uncurry-this-clause');
var getOwnPropertyDescriptor = require('../internals/object-get-own-property-descriptor').f;
var toLength = require('../internals/to-length');
var toString = require('../internals/to-string');
var notARegExp = require('../internals/not-a-regexp');
var requireObjectCoercible = require('../internals/require-object-coercible');
var correctIsRegExpLogic = require('../internals/correct-is-regexp-logic');
var IS_PURE = require('../internals/is-pure');

var stringSlice = uncurryThis(''.slice);
var min = Math.min;

var CORRECT_IS_REGEXP_LOGIC = correctIsRegExpLogic('startsWith');
// https://github.com/zloirock/core-js/pull/702
var MDN_POLYFILL_BUG = !IS_PURE && !CORRECT_IS_REGEXP_LOGIC && !!function () {
  var descriptor = getOwnPropertyDescriptor(String.prototype, 'startsWith');
  return descriptor && !descriptor.writable;
}();

// `String.prototype.startsWith` method
// https://tc39.es/ecma262/#sec-string.prototype.startswith
$({ target: 'String', proto: true, forced: !MDN_POLYFILL_BUG && !CORRECT_IS_REGEXP_LOGIC }, {
  startsWith: function startsWith(searchString /* , position = 0 */) {
    var that = toString(requireObjectCoercible(this));
    notARegExp(searchString);
    var search = toString(searchString);
    var index = toLength(min(arguments.length > 1 ? arguments[1] : undefined, that.length));
    return stringSlice(that, index, index + search.length) === search;
  }
});

},{"../internals/correct-is-regexp-logic":29,"../internals/export":48,"../internals/function-uncurry-this-clause":55,"../internals/is-pure":77,"../internals/not-a-regexp":88,"../internals/object-get-own-property-descriptor":94,"../internals/require-object-coercible":106,"../internals/to-length":120,"../internals/to-string":125}],144:[function(require,module,exports){
'use strict';
var globalThis = require('../internals/global-this');
var DOMIterables = require('../internals/dom-iterables');
var DOMTokenListPrototype = require('../internals/dom-token-list-prototype');
var ArrayIteratorMethods = require('../modules/es.array.iterator');
var createNonEnumerableProperty = require('../internals/create-non-enumerable-property');
var setToStringTag = require('../internals/set-to-string-tag');
var wellKnownSymbol = require('../internals/well-known-symbol');

var ITERATOR = wellKnownSymbol('iterator');
var ArrayValues = ArrayIteratorMethods.values;

var handlePrototype = function (CollectionPrototype, COLLECTION_NAME) {
  if (CollectionPrototype) {
    // some Chrome versions have non-configurable methods on DOMTokenList
    if (CollectionPrototype[ITERATOR] !== ArrayValues) try {
      createNonEnumerableProperty(CollectionPrototype, ITERATOR, ArrayValues);
    } catch (error) {
      CollectionPrototype[ITERATOR] = ArrayValues;
    }
    setToStringTag(CollectionPrototype, COLLECTION_NAME, true);
    if (DOMIterables[COLLECTION_NAME]) for (var METHOD_NAME in ArrayIteratorMethods) {
      // some Chrome versions have non-configurable methods on DOMTokenList
      if (CollectionPrototype[METHOD_NAME] !== ArrayIteratorMethods[METHOD_NAME]) try {
        createNonEnumerableProperty(CollectionPrototype, METHOD_NAME, ArrayIteratorMethods[METHOD_NAME]);
      } catch (error) {
        CollectionPrototype[METHOD_NAME] = ArrayIteratorMethods[METHOD_NAME];
      }
    }
  }
};

for (var COLLECTION_NAME in DOMIterables) {
  handlePrototype(globalThis[COLLECTION_NAME] && globalThis[COLLECTION_NAME].prototype, COLLECTION_NAME);
}

handlePrototype(DOMTokenListPrototype, 'DOMTokenList');

},{"../internals/create-non-enumerable-property":32,"../internals/dom-iterables":42,"../internals/dom-token-list-prototype":43,"../internals/global-this":61,"../internals/set-to-string-tag":108,"../internals/well-known-symbol":134,"../modules/es.array.iterator":137}],145:[function(require,module,exports){
'use strict';
// TODO: in core-js@4, move /modules/ dependencies to public entries for better optimization by tools like `preset-env`
require('../modules/es.array.iterator');
var $ = require('../internals/export');
var globalThis = require('../internals/global-this');
var safeGetBuiltIn = require('../internals/safe-get-built-in');
var call = require('../internals/function-call');
var uncurryThis = require('../internals/function-uncurry-this');
var DESCRIPTORS = require('../internals/descriptors');
var USE_NATIVE_URL = require('../internals/url-constructor-detection');
var percentCoding = require('../internals/url-percent-coding');
var defineBuiltIn = require('../internals/define-built-in');
var defineBuiltInAccessor = require('../internals/define-built-in-accessor');
var defineBuiltIns = require('../internals/define-built-ins');
var setToStringTag = require('../internals/set-to-string-tag');
var createIteratorConstructor = require('../internals/iterator-create-constructor');
var InternalStateModule = require('../internals/internal-state');
var anInstance = require('../internals/an-instance');
var isCallable = require('../internals/is-callable');
var hasOwn = require('../internals/has-own-property');
var bind = require('../internals/function-bind-context');
var classof = require('../internals/classof');
var anObject = require('../internals/an-object');
var isObject = require('../internals/is-object');
var $toString = require('../internals/to-string');
var create = require('../internals/object-create');
var createPropertyDescriptor = require('../internals/create-property-descriptor');
var getIterator = require('../internals/get-iterator-internal');
var getIteratorMethod = require('../internals/get-iterator-method-internal');
var createIterResultObject = require('../internals/create-iter-result-object');
var validateArgumentsLength = require('../internals/validate-arguments-length');
var wellKnownSymbol = require('../internals/well-known-symbol');
var arraySort = require('../internals/array-sort');

var ITERATOR = wellKnownSymbol('iterator');
var URL_SEARCH_PARAMS = 'URLSearchParams';
var URL_SEARCH_PARAMS_ITERATOR = URL_SEARCH_PARAMS + 'Iterator';
var setInternalState = InternalStateModule.set;
var getInternalParamsState = InternalStateModule.getterFor(URL_SEARCH_PARAMS);
var getInternalIteratorState = InternalStateModule.getterFor(URL_SEARCH_PARAMS_ITERATOR);
var percentDecode = percentCoding.decode;
var percentEncode = percentCoding.encode;

var nativeFetch = safeGetBuiltIn('fetch');
var NativeRequest = safeGetBuiltIn('Request');
var Headers = safeGetBuiltIn('Headers');
var RequestPrototype = NativeRequest && NativeRequest.prototype;
var HeadersPrototype = Headers && Headers.prototype;
var TypeError = globalThis.TypeError;
var charAt = uncurryThis(''.charAt);
var join = uncurryThis([].join);
var push = uncurryThis([].push);
var replace = uncurryThis(''.replace);
var shift = uncurryThis([].shift);
var splice = uncurryThis([].splice);
var split = uncurryThis(''.split);
var stringSlice = uncurryThis(''.slice);

var plus = /\+/g;

// https://url.spec.whatwg.org/#urlencoded-parsing - `+` decodes to a space
var decodeQueryComponent = function (input) {
  return percentDecode(replace(input, plus, ' '));
};

var find = /[!'()~]|%20/g;

var replacements = {
  '!': '%21',
  "'": '%27',
  '(': '%28',
  ')': '%29',
  '~': '%7E',
  '%20': '+'
};

var replacer = function (match) {
  return replacements[match];
};

var serialize = function (it) {
  return replace(percentEncode(it), find, replacer);
};

var URLSearchParamsIterator = createIteratorConstructor(function Iterator(params, kind) {
  setInternalState(this, {
    type: URL_SEARCH_PARAMS_ITERATOR,
    target: getInternalParamsState(params).entries,
    index: 0,
    kind: kind
  });
}, URL_SEARCH_PARAMS, function next() {
  var state = getInternalIteratorState(this);
  var target = state.target;
  var index = state.index++;
  if (!target || index >= target.length) {
    state.target = null;
    return createIterResultObject(undefined, true);
  }
  var entry = target[index];
  switch (state.kind) {
    case 'keys': return createIterResultObject(entry.key, false);
    case 'values': return createIterResultObject(entry.value, false);
  } return createIterResultObject([entry.key, entry.value], false);
}, true);

var URLSearchParamsState = function (init) {
  this.entries = [];
  this.url = null;

  if (init !== undefined) {
    if (isObject(init)) this.parseObject(init);
    else this.parseQuery(typeof init == 'string' ? charAt(init, 0) === '?' ? stringSlice(init, 1) : init : $toString(init));
  }
};

URLSearchParamsState.prototype = {
  type: URL_SEARCH_PARAMS,
  bindURL: function (url) {
    this.url = url;
    this.update();
  },
  parseObject: function (object) {
    var entries = this.entries;
    var iteratorMethod = getIteratorMethod(object);
    var iterator, next, step, entryIterator, entryNext, first, second;

    if (iteratorMethod) {
      iterator = getIterator(object, iteratorMethod);
      next = iterator.next;
      while (!(step = call(next, iterator)).done) {
        entryIterator = getIterator(anObject(step.value));
        entryNext = entryIterator.next;
        if (
          (first = call(entryNext, entryIterator)).done ||
          (second = call(entryNext, entryIterator)).done ||
          !call(entryNext, entryIterator).done
        ) throw new TypeError('Expected sequence with length 2');
        push(entries, { key: $toString(first.value), value: $toString(second.value) });
      }
    } else for (var key in object) if (hasOwn(object, key)) {
      push(entries, { key: key, value: $toString(object[key]) });
    }
  },
  parseQuery: function (query) {
    if (query) {
      var entries = this.entries;
      var attributes = split(query, '&');
      var index = 0;
      var attribute, entry;
      while (index < attributes.length) {
        attribute = attributes[index++];
        if (attribute.length) {
          entry = split(attribute, '=');
          push(entries, {
            key: decodeQueryComponent(shift(entry)),
            value: decodeQueryComponent(join(entry, '='))
          });
        }
      }
    }
  },
  serialize: function () {
    var entries = this.entries;
    var result = [];
    var index = 0;
    var entry;
    while (index < entries.length) {
      entry = entries[index++];
      push(result, serialize(entry.key) + '=' + serialize(entry.value));
    } return join(result, '&');
  },
  update: function () {
    this.entries.length = 0;
    this.parseQuery(this.url.query);
  },
  updateURL: function () {
    if (this.url) this.url.update();
  }
};

// `URLSearchParams` constructor
// https://url.spec.whatwg.org/#interface-urlsearchparams
var URLSearchParamsConstructor = function URLSearchParams(/* init */) {
  anInstance(this, URLSearchParamsPrototype);
  var init = arguments.length > 0 ? arguments[0] : undefined;
  var state = setInternalState(this, new URLSearchParamsState(init));
  if (!DESCRIPTORS) this.size = state.entries.length;
};

var URLSearchParamsPrototype = URLSearchParamsConstructor.prototype;

defineBuiltIns(URLSearchParamsPrototype, {
  // `URLSearchParams.prototype.append` method
  // https://url.spec.whatwg.org/#dom-urlsearchparams-append
  append: function append(name, value) {
    var state = getInternalParamsState(this);
    validateArgumentsLength(arguments.length, 2);
    push(state.entries, { key: $toString(name), value: $toString(value) });
    if (!DESCRIPTORS) this.size++;
    state.updateURL();
  },
  // `URLSearchParams.prototype.delete` method
  // https://url.spec.whatwg.org/#dom-urlsearchparams-delete
  'delete': function (name /* , value */) {
    var state = getInternalParamsState(this);
    var length = validateArgumentsLength(arguments.length, 1);
    var entries = state.entries;
    var key = $toString(name);
    var $value = length < 2 ? undefined : arguments[1];
    var value = $value === undefined ? $value : $toString($value);
    var index = 0;
    while (index < entries.length) {
      var entry = entries[index];
      if (entry.key === key && (value === undefined || entry.value === value)) {
        splice(entries, index, 1);
      } else index++;
    }
    if (!DESCRIPTORS) this.size = entries.length;
    state.updateURL();
  },
  // `URLSearchParams.prototype.get` method
  // https://url.spec.whatwg.org/#dom-urlsearchparams-get
  get: function get(name) {
    var entries = getInternalParamsState(this).entries;
    validateArgumentsLength(arguments.length, 1);
    var key = $toString(name);
    var index = 0;
    for (; index < entries.length; index++) {
      if (entries[index].key === key) return entries[index].value;
    }
    return null;
  },
  // `URLSearchParams.prototype.getAll` method
  // https://url.spec.whatwg.org/#dom-urlsearchparams-getall
  getAll: function getAll(name) {
    var entries = getInternalParamsState(this).entries;
    validateArgumentsLength(arguments.length, 1);
    var key = $toString(name);
    var result = [];
    var index = 0;
    for (; index < entries.length; index++) {
      if (entries[index].key === key) push(result, entries[index].value);
    }
    return result;
  },
  // `URLSearchParams.prototype.has` method
  // https://url.spec.whatwg.org/#dom-urlsearchparams-has
  has: function has(name /* , value */) {
    var entries = getInternalParamsState(this).entries;
    var length = validateArgumentsLength(arguments.length, 1);
    var key = $toString(name);
    var $value = length < 2 ? undefined : arguments[1];
    var value = $value === undefined ? $value : $toString($value);
    var index = 0;
    while (index < entries.length) {
      var entry = entries[index++];
      if (entry.key === key && (value === undefined || entry.value === value)) return true;
    }
    return false;
  },
  // `URLSearchParams.prototype.set` method
  // https://url.spec.whatwg.org/#dom-urlsearchparams-set
  set: function set(name, value) {
    var state = getInternalParamsState(this);
    validateArgumentsLength(arguments.length, 2);
    var entries = state.entries;
    var found = false;
    var key = $toString(name);
    var val = $toString(value);
    var index = 0;
    var entry;
    for (; index < entries.length; index++) {
      entry = entries[index];
      if (entry.key === key) {
        if (found) splice(entries, index--, 1);
        else {
          found = true;
          entry.value = val;
        }
      }
    }
    if (!found) push(entries, { key: key, value: val });
    if (!DESCRIPTORS) this.size = entries.length;
    state.updateURL();
  },
  // `URLSearchParams.prototype.sort` method
  // https://url.spec.whatwg.org/#dom-urlsearchparams-sort
  sort: function sort() {
    var state = getInternalParamsState(this);
    arraySort(state.entries, function (a, b) {
      return a.key > b.key ? 1 : -1;
    });
    state.updateURL();
  },
  // `URLSearchParams.prototype.forEach` method
  forEach: function forEach(callback /* , thisArg */) {
    var entries = getInternalParamsState(this).entries;
    var boundFunction = bind(callback, arguments.length > 1 ? arguments[1] : undefined);
    var index = 0;
    var entry;
    while (index < entries.length) {
      entry = entries[index++];
      boundFunction(entry.value, entry.key, this);
    }
  },
  // `URLSearchParams.prototype.keys` method
  keys: function keys() {
    return new URLSearchParamsIterator(this, 'keys');
  },
  // `URLSearchParams.prototype.values` method
  values: function values() {
    return new URLSearchParamsIterator(this, 'values');
  },
  // `URLSearchParams.prototype.entries` method
  entries: function entries() {
    return new URLSearchParamsIterator(this, 'entries');
  }
}, { enumerable: true });

// `URLSearchParams.prototype[@@iterator]` method
defineBuiltIn(URLSearchParamsPrototype, ITERATOR, URLSearchParamsPrototype.entries, { name: 'entries' });

// `URLSearchParams.prototype.toString` method
// https://url.spec.whatwg.org/#urlsearchparams-stringification-behavior
defineBuiltIn(URLSearchParamsPrototype, 'toString', function toString() {
  return getInternalParamsState(this).serialize();
}, { enumerable: true });

// `URLSearchParams.prototype.size` getter
// https://url.spec.whatwg.org/#dom-urlsearchparams-size
if (DESCRIPTORS) defineBuiltInAccessor(URLSearchParamsPrototype, 'size', {
  get: function size() {
    return getInternalParamsState(this).entries.length;
  },
  configurable: true,
  enumerable: true
});

setToStringTag(URLSearchParamsConstructor, URL_SEARCH_PARAMS);

$({ global: true, constructor: true, forced: !USE_NATIVE_URL }, {
  URLSearchParams: URLSearchParamsConstructor
});

// Wrap `fetch` and `Request` for correct work with polyfilled `URLSearchParams`
if (!USE_NATIVE_URL && isCallable(Headers)) {
  var headersHas = uncurryThis(HeadersPrototype.has);
  var headersSet = uncurryThis(HeadersPrototype.set);

  var wrapRequestOptions = function (init) {
    if (isObject(init)) {
      var body = init.body;
      var headers;
      if (classof(body) === URL_SEARCH_PARAMS) {
        headers = init.headers ? new Headers(init.headers) : new Headers();
        if (!headersHas(headers, 'content-type')) {
          headersSet(headers, 'content-type', 'application/x-www-form-urlencoded;charset=UTF-8');
        }
        return create(init, {
          body: createPropertyDescriptor(0, $toString(body)),
          headers: createPropertyDescriptor(0, headers)
        });
      }
    } return init;
  };

  if (isCallable(nativeFetch)) {
    $({ global: true, enumerable: true, dontCallGetSet: true, forced: true }, {
      fetch: function fetch(input /* , init */) {
        return nativeFetch(input, arguments.length > 1 ? wrapRequestOptions(arguments[1]) : {});
      }
    });
  }

  if (isCallable(NativeRequest)) {
    var RequestConstructor = function Request(input /* , init */) {
      anInstance(this, RequestPrototype);
      return new NativeRequest(input, arguments.length > 1 ? wrapRequestOptions(arguments[1]) : {});
    };

    RequestPrototype.constructor = RequestConstructor;
    RequestConstructor.prototype = RequestPrototype;

    $({ global: true, constructor: true, dontCallGetSet: true, forced: true }, {
      Request: RequestConstructor
    });
  }
}

module.exports = {
  URLSearchParams: URLSearchParamsConstructor,
  getState: getInternalParamsState
};

},{"../internals/an-instance":17,"../internals/an-object":18,"../internals/array-sort":23,"../internals/classof":27,"../internals/create-iter-result-object":31,"../internals/create-property-descriptor":33,"../internals/define-built-in":36,"../internals/define-built-in-accessor":35,"../internals/define-built-ins":37,"../internals/descriptors":39,"../internals/export":48,"../internals/function-bind-context":50,"../internals/function-call":52,"../internals/function-uncurry-this":56,"../internals/get-iterator-internal":58,"../internals/get-iterator-method-internal":59,"../internals/global-this":61,"../internals/has-own-property":62,"../internals/internal-state":68,"../internals/is-callable":71,"../internals/is-object":75,"../internals/iterator-create-constructor":81,"../internals/object-create":91,"../internals/safe-get-built-in":107,"../internals/set-to-string-tag":108,"../internals/to-string":125,"../internals/url-constructor-detection":128,"../internals/url-percent-coding":129,"../internals/validate-arguments-length":132,"../internals/well-known-symbol":134,"../modules/es.array.iterator":137}],146:[function(require,module,exports){
'use strict';
var defineBuiltIn = require('../internals/define-built-in');
var uncurryThis = require('../internals/function-uncurry-this');
var toString = require('../internals/to-string');
var validateArgumentsLength = require('../internals/validate-arguments-length');

var $URLSearchParams = URLSearchParams;
var URLSearchParamsPrototype = $URLSearchParams.prototype;
var append = uncurryThis(URLSearchParamsPrototype.append);
var $delete = uncurryThis(URLSearchParamsPrototype['delete']);
var forEach = uncurryThis(URLSearchParamsPrototype.forEach);
var push = uncurryThis([].push);
var params = new $URLSearchParams('a=1&a=2&b=3');

params['delete']('a', 1);
// `undefined` case is a Chromium 117 bug
// https://bugs.chromium.org/p/v8/issues/detail?id=14222
params['delete']('b', undefined);

if (params + '' !== 'a=2') {
  defineBuiltIn(URLSearchParamsPrototype, 'delete', function (name /* , value */) {
    var length = arguments.length;
    var $value = length < 2 ? undefined : arguments[1];
    if (length && $value === undefined) return $delete(this, name);
    var entries = [];
    forEach(this, function (v, k) { // also validates `this`
      push(entries, { key: k, value: v });
    });
    validateArgumentsLength(length, 1);
    var key = toString(name);
    var value = toString($value);
    var index = 0;
    var entriesLength = entries.length;
    var entry;
    while (index < entriesLength) {
      entry = entries[index];
      $delete(this, entry.key);
      index++;
    }
    index = 0;
    while (index < entriesLength) {
      entry = entries[index++];
      if (!(entry.key === key && entry.value === value)) append(this, entry.key, entry.value);
    }
  }, { enumerable: true, unsafe: true });
}

},{"../internals/define-built-in":36,"../internals/function-uncurry-this":56,"../internals/to-string":125,"../internals/validate-arguments-length":132}],147:[function(require,module,exports){
'use strict';
var defineBuiltIn = require('../internals/define-built-in');
var uncurryThis = require('../internals/function-uncurry-this');
var toString = require('../internals/to-string');
var validateArgumentsLength = require('../internals/validate-arguments-length');

var $URLSearchParams = URLSearchParams;
var URLSearchParamsPrototype = $URLSearchParams.prototype;
var getAll = uncurryThis(URLSearchParamsPrototype.getAll);
var $has = uncurryThis(URLSearchParamsPrototype.has);
var params = new $URLSearchParams('a=1');

// `undefined` case is a Chromium 117 bug
// https://bugs.chromium.org/p/v8/issues/detail?id=14222
if (params.has('a', 2) || !params.has('a', undefined)) {
  defineBuiltIn(URLSearchParamsPrototype, 'has', function has(name /* , value */) {
    var length = arguments.length;
    var $value = length < 2 ? undefined : arguments[1];
    if (length && $value === undefined) return $has(this, name);
    var values = getAll(this, name); // also validates `this`
    validateArgumentsLength(length, 1);
    var value = toString($value);
    var index = 0;
    while (index < values.length) {
      if (values[index++] === value) return true;
    } return false;
  }, { enumerable: true, unsafe: true });
}

},{"../internals/define-built-in":36,"../internals/function-uncurry-this":56,"../internals/to-string":125,"../internals/validate-arguments-length":132}],148:[function(require,module,exports){
'use strict';
// TODO: Remove this module from `core-js@4` since it's replaced to module below
require('../modules/web.url-search-params.constructor');

},{"../modules/web.url-search-params.constructor":145}],149:[function(require,module,exports){
'use strict';
var DESCRIPTORS = require('../internals/descriptors');
var uncurryThis = require('../internals/function-uncurry-this');
var defineBuiltInAccessor = require('../internals/define-built-in-accessor');

var URLSearchParamsPrototype = URLSearchParams.prototype;
var forEach = uncurryThis(URLSearchParamsPrototype.forEach);

// `URLSearchParams.prototype.size` getter
// https://github.com/whatwg/url/pull/734
if (DESCRIPTORS && !('size' in URLSearchParamsPrototype)) {
  defineBuiltInAccessor(URLSearchParamsPrototype, 'size', {
    get: function size() {
      var count = 0;
      forEach(this, function () { count++; });
      return count;
    },
    configurable: true,
    enumerable: true
  });
}

},{"../internals/define-built-in-accessor":35,"../internals/descriptors":39,"../internals/function-uncurry-this":56}],150:[function(require,module,exports){
'use strict';
var parent = require('../../es/array/from');

module.exports = parent;

},{"../../es/array/from":8}],151:[function(require,module,exports){
'use strict';
var parent = require('../../es/array/includes');

module.exports = parent;

},{"../../es/array/includes":9}],152:[function(require,module,exports){
'use strict';
var parent = require('../../es/number/is-finite');

module.exports = parent;

},{"../../es/number/is-finite":10}],153:[function(require,module,exports){
'use strict';
var parent = require('../../es/object/assign');

module.exports = parent;

},{"../../es/object/assign":11}],154:[function(require,module,exports){
'use strict';
var parent = require('../../es/string/pad-start');

module.exports = parent;

},{"../../es/string/pad-start":12}],155:[function(require,module,exports){
'use strict';
var parent = require('../../es/string/starts-with');

module.exports = parent;

},{"../../es/string/starts-with":13}],156:[function(require,module,exports){
'use strict';
var parent = require('../../web/url-search-params');
require('../../modules/web.dom-collections.iterator');

module.exports = parent;

},{"../../modules/web.dom-collections.iterator":144,"../../web/url-search-params":157}],157:[function(require,module,exports){
'use strict';
require('../modules/web.url-search-params');
require('../modules/web.url-search-params.delete');
require('../modules/web.url-search-params.has');
require('../modules/web.url-search-params.size');
var path = require('../internals/path');

module.exports = path.URLSearchParams;

},{"../internals/path":105,"../modules/web.url-search-params":148,"../modules/web.url-search-params.delete":146,"../modules/web.url-search-params.has":147,"../modules/web.url-search-params.size":149}],158:[function(require,module,exports){
require('core-js/actual/array/from');
require('core-js/actual/array/includes');
require('core-js/actual/string/starts-with');
require('core-js/actual/string/pad-start');
require('core-js/actual/object/assign');
require('core-js/actual/number/is-finite');
require('core-js/actual/url-search-params');

},{"core-js/actual/array/from":1,"core-js/actual/array/includes":2,"core-js/actual/number/is-finite":3,"core-js/actual/object/assign":4,"core-js/actual/string/pad-start":5,"core-js/actual/string/starts-with":6,"core-js/actual/url-search-params":7}]},{},[158]);

/* Generated from sw-source.js with Babel preset-env, target Chrome 40 syntax. */
function _typeof(o) { "@babel/helpers - typeof"; return _typeof = "function" == typeof Symbol && "symbol" == typeof Symbol.iterator ? function (o) { return typeof o; } : function (o) { return o && "function" == typeof Symbol && o.constructor === Symbol && o !== Symbol.prototype ? "symbol" : typeof o; }, _typeof(o); }
function _toConsumableArray(r) { return _arrayWithoutHoles(r) || _iterableToArray(r) || _unsupportedIterableToArray(r) || _nonIterableSpread(); }
function _nonIterableSpread() { throw new TypeError("Invalid attempt to spread non-iterable instance.\nIn order to be iterable, non-array objects must have a [Symbol.iterator]() method."); }
function _iterableToArray(r) { if ("undefined" != typeof Symbol && null != r[Symbol.iterator] || null != r["@@iterator"]) return Array.from(r); }
function _arrayWithoutHoles(r) { if (Array.isArray(r)) return _arrayLikeToArray(r); }
function _regeneratorValues(e) { if (null != e) { var t = e["function" == typeof Symbol && Symbol.iterator || "@@iterator"], r = 0; if (t) return t.call(e); if ("function" == typeof e.next) return e; if (!isNaN(e.length)) return { next: function next() { return e && r >= e.length && (e = void 0), { value: e && e[r++], done: !e }; } }; } throw new TypeError(_typeof(e) + " is not iterable"); }
function _createForOfIteratorHelper(r, e) { var t = "undefined" != typeof Symbol && r[Symbol.iterator] || r["@@iterator"]; if (!t) { if (Array.isArray(r) || (t = _unsupportedIterableToArray(r)) || e && r && "number" == typeof r.length) { t && (r = t); var _n = 0, F = function F() {}; return { s: F, n: function n() { return _n >= r.length ? { done: !0 } : { done: !1, value: r[_n++] }; }, e: function e(r) { throw r; }, f: F }; } throw new TypeError("Invalid attempt to iterate non-iterable instance.\nIn order to be iterable, non-array objects must have a [Symbol.iterator]() method."); } var o, a = !0, u = !1; return { s: function s() { t = t.call(r); }, n: function n() { var r = t.next(); return a = r.done, r; }, e: function e(r) { u = !0, o = r; }, f: function f() { try { a || null == t.return || t.return(); } finally { if (u) throw o; } } }; }
function _unsupportedIterableToArray(r, a) { if (r) { if ("string" == typeof r) return _arrayLikeToArray(r, a); var t = {}.toString.call(r).slice(8, -1); return "Object" === t && r.constructor && (t = r.constructor.name), "Map" === t || "Set" === t ? Array.from(r) : "Arguments" === t || /^(?:Ui|I)nt(?:8|16|32)(?:Clamped)?Array$/.test(t) ? _arrayLikeToArray(r, a) : void 0; } }
function _arrayLikeToArray(r, a) { (null == a || a > r.length) && (a = r.length); for (var e = 0, n = Array(a); e < a; e++) n[e] = r[e]; return n; }
function _regenerator() { /*! regenerator-runtime -- Copyright (c) 2014-present, Facebook, Inc. -- license (MIT): https://github.com/babel/babel/blob/main/packages/babel-helpers/LICENSE */ var e, t, r = "function" == typeof Symbol ? Symbol : {}, n = r.iterator || "@@iterator", o = r.toStringTag || "@@toStringTag"; function i(r, n, o, i) { var c = n && n.prototype instanceof Generator ? n : Generator, u = Object.create(c.prototype); return _regeneratorDefine2(u, "_invoke", function (r, n, o) { var i, c, u, f = 0, p = o || [], y = !1, G = { p: 0, n: 0, v: e, a: d, f: d.bind(e, 4), d: function d(t, r) { return i = t, c = 0, u = e, G.n = r, a; } }; function d(r, n) { for (c = r, u = n, t = 0; !y && f && !o && t < p.length; t++) { var o, i = p[t], d = G.p, l = i[2]; r > 3 ? (o = l === n) && (u = i[(c = i[4]) ? 5 : (c = 3, 3)], i[4] = i[5] = e) : i[0] <= d && ((o = r < 2 && d < i[1]) ? (c = 0, G.v = n, G.n = i[1]) : d < l && (o = r < 3 || i[0] > n || n > l) && (i[4] = r, i[5] = n, G.n = l, c = 0)); } if (o || r > 1) return a; throw y = !0, n; } return function (o, p, l) { if (f > 1) throw TypeError("Generator is already running"); for (y && 1 === p && d(p, l), c = p, u = l; (t = c < 2 ? e : u) || !y;) { i || (c ? (c > 1 && (G.n = c < 3 ? -1 : u), d(c, u)) : G.v = u); try { if (f = 2, i) { if (c || (o = "next"), t = i[o]) { if (!(t = t.call(i, u))) throw TypeError("iterator result is not an object"); if (!t.done) return t; u = t.value, c < 2 && (c = 0); } else 1 === c && (t = i.return) && t.call(i), c < 2 && (u = TypeError("The iterator does not provide a '" + o + "' method"), c = 1); i = e; } else if ((t = (y = G.n < 0) ? u : r.call(n, G)) !== a) break; } catch (t) { i = e, c = 1, u = t; } finally { f = 1; } } return { value: t, done: y }; }; }(r, o, i), !0), u; } var a = {}; function Generator() {} function GeneratorFunction() {} function GeneratorFunctionPrototype() {} t = Object.getPrototypeOf; var c = [][n] ? t(t([][n]())) : (_regeneratorDefine2(t = {}, n, function () { return this; }), t), u = GeneratorFunctionPrototype.prototype = Generator.prototype = Object.create(c); function f(e) { return Object.setPrototypeOf ? Object.setPrototypeOf(e, GeneratorFunctionPrototype) : (e.__proto__ = GeneratorFunctionPrototype, _regeneratorDefine2(e, o, "GeneratorFunction")), e.prototype = Object.create(u), e; } return GeneratorFunction.prototype = GeneratorFunctionPrototype, _regeneratorDefine2(u, "constructor", GeneratorFunctionPrototype), _regeneratorDefine2(GeneratorFunctionPrototype, "constructor", GeneratorFunction), GeneratorFunction.displayName = "GeneratorFunction", _regeneratorDefine2(GeneratorFunctionPrototype, o, "GeneratorFunction"), _regeneratorDefine2(u), _regeneratorDefine2(u, o, "Generator"), _regeneratorDefine2(u, n, function () { return this; }), _regeneratorDefine2(u, "toString", function () { return "[object Generator]"; }), (_regenerator = function _regenerator() { return { w: i, m: f }; })(); }
function _regeneratorDefine2(e, r, n, t) { var i = Object.defineProperty; try { i({}, "", {}); } catch (e) { i = 0; } _regeneratorDefine2 = function _regeneratorDefine(e, r, n, t) { function o(r, n) { _regeneratorDefine2(e, r, function (e) { return this._invoke(r, n, e); }); } r ? i ? i(e, r, { value: n, enumerable: !t, configurable: !t, writable: !t }) : e[r] = n : (o("next", 0), o("throw", 1), o("return", 2)); }, _regeneratorDefine2(e, r, n, t); }
function asyncGeneratorStep(n, t, e, r, o, a, c) { try { var i = n[a](c), u = i.value; } catch (n) { return void e(n); } i.done ? t(u) : Promise.resolve(u).then(r, o); }
function _asyncToGenerator(n) { return function () { var t = this, e = arguments; return new Promise(function (r, o) { var a = n.apply(t, e); function _next(n) { asyncGeneratorStep(a, r, o, _next, _throw, "next", n); } function _throw(n) { asyncGeneratorStep(a, r, o, _next, _throw, "throw", n); } _next(void 0); }); }; }
if (self.WSM_PORTAL_WORKER_CONFIG) {
  var p16DB = function p16DB() {
    return new Promise(function (resolve, reject) {
      var r = indexedDB.open('WSM_Offline_DB');
      r.onupgradeneeded = function () {
        r.transaction.abort();
      };
      r.onerror = function () {
        return reject(r.error);
      };
      r.onsuccess = function () {
        if (!r.result.objectStoreNames.contains('settings')) {
          r.result.close();
          reject(new Error('Existing stores unavailable'));
        } else resolve(r.result);
      };
    });
  };
  var p16Store = /*#__PURE__*/function () {
    var _ref = _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee(mode, operation) {
      var db;
      return _regenerator().w(function (_context) {
        while (1) switch (_context.n) {
          case 0:
            _context.n = 1;
            return p16DB();
          case 1:
            db = _context.v;
            return _context.a(2, new Promise(function (resolve, reject) {
              var tx = db.transaction('settings', mode),
                s = tx.objectStore('settings');
              var value;
              var r = operation(s);
              if (r) {
                r.onsuccess = function () {
                  value = r.result;
                };
              }
              tx.oncomplete = function () {
                db.close();
                resolve(value);
              };
              tx.onerror = function () {
                db.close();
                reject(tx.error);
              };
            }));
        }
      }, _callee);
    }));
    return function p16Store(_x, _x2) {
      return _ref.apply(this, arguments);
    };
  }();
  var p16Records = /*#__PURE__*/function () {
    var _ref2 = _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee2() {
      return _regenerator().w(function (_context2) {
        while (1) switch (_context2.n) {
          case 0:
            return _context2.a(2, p16Store('readonly', function (s) {
              return s.getAll();
            }));
        }
      }, _callee2);
    }));
    return function p16Records() {
      return _ref2.apply(this, arguments);
    };
  }();
  var p16Put = /*#__PURE__*/function () {
    var _ref3 = _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee3(row) {
      var result;
      return _regenerator().w(function (_context3) {
        while (1) switch (_context3.n) {
          case 0:
            _context3.n = 1;
            return p16Store('readwrite', function (s) { return s.put(row); });
          case 1:
            result = _context3.v;
            if (!(row && String(row.key || '').startsWith('portal16:outbox:') && row.status === 'pending' && self.registration && self.registration.sync && typeof self.registration.sync.register === 'function')) { _context3.n = 4; break; }
            _context3.p = 2; _context3.n = 3;
            return self.registration.sync.register('wsm-portal16-sync');
          case 3:
            _context3.n = 4; break;
          case 4:
            _context3.p = 4;
            return _context3.a(2, result);
        }
      }, _callee3, null, [[2, 4]]);
    }));
    return function p16Put(_x3) {
      return _ref3.apply(this, arguments);
    };
  }();
  var p16ClaimRow = /*#__PURE__*/function () {
    var _ref4 = _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee4(key) {
      var db;
      return _regenerator().w(function (_context4) {
        while (1) switch (_context4.n) {
          case 0:
            _context4.n = 1;
            return p16DB();
          case 1:
            db = _context4.v;
            return _context4.a(2, new Promise(function (resolve, reject) {
              var tx = db.transaction('settings', 'readwrite'),
                s = tx.objectStore('settings'),
                r = s.get(key);
              var row = null;
              r.onsuccess = function () {
                var v = r.result;
                if (!v || v.status === 'done' || v.status === 'failed' || v.status === 'processing' && Date.now() - v.updated_at < 60000) return;
                v.status = 'processing';
                v.updated_at = Date.now();
                v.attempts = (v.attempts || 0) + 1;
                s.put(v);
                row = v;
              };
              tx.oncomplete = function () {
                db.close();
                resolve(row);
              };
              tx.onerror = function () {
                db.close();
                reject(tx.error);
              };
            }));
        }
      }, _callee4);
    }));
    return function p16ClaimRow(_x4) {
      return _ref4.apply(this, arguments);
    };
  }();
  var p16Tell = /*#__PURE__*/function () {
    var _ref5 = _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee5() {
      var _iterator, _step, c, _t;
      return _regenerator().w(function (_context5) {
        while (1) switch (_context5.n) {
          case 0:
            _t = _createForOfIteratorHelper;
            _context5.n = 1;
            return self.clients.matchAll({
              type: 'window',
              includeUncontrolled: true
            });
          case 1:
            _iterator = _t(_context5.v);
            try {
              for (_iterator.s(); !(_step = _iterator.n()).done;) {
                c = _step.value;
                if (c.url.startsWith(P16C.home)) c.postMessage({
                  type: 'PORTAL16_SYNC_FINISHED'
                });
              }
            } catch (err) {
              _iterator.e(err);
            } finally {
              _iterator.f();
            }
          case 2:
            return _context5.a(2);
        }
      }, _callee5);
    }));
    return function p16Tell() {
      return _ref5.apply(this, arguments);
    };
  }();
  function p16ResponseData(response) {
    return response.text().then(function (raw) {
      if (!raw) return {};
      try { return JSON.parse(raw); } catch (error) { return { message: response.ok ? '' : raw.slice(0, 300) }; }
    });
  }
  var p16Run = /*#__PURE__*/function () {
    var _ref6 = _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee7() {
      return _regenerator().w(function (_context8) {
        while (1) switch (_context8.n) {
          case 0:
            if (!p16Running) {
              _context8.n = 1;
              break;
            }
            return _context8.a(2, p16Running);
          case 1:
            p16Running = _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee6() {
              var rows, paths, queued, checked, _iterator2, _step2, _loop, _ret, _t4;
              return _regenerator().w(function (_context7) {
                while (1) switch (_context7.p = _context7.n) {
                  case 0:
                    _context7.n = 1;
                    return p16Records();
                  case 1:
                    rows = _context7.v;
                    paths = {
                      buffet: '/buffet/order',
                      weight: '/progress',
                      feedback: '/feedback',
                      support: '/feedback',
                      profile: '/profile',
                      supplement_schedule: '/supplement/schedules',
                      supplement_dose: '/supplement/dose'
                    };
                    queued = rows.filter(function (r) {
                      return r && r.key && r.key.startsWith('portal16:outbox:') && ['pending', 'processing'].includes(r.status);
                    }).sort(function (a, b) {
                      return a.created_at - b.created_at;
                    });
                    checked = new Map();
                    _iterator2 = _createForOfIteratorHelper(queued);
                    _context7.p = 2;
                    _loop = /*#__PURE__*/_regenerator().m(function _loop() {
                      var initial, auth, api, row, identity, _data, response, data, _t2, _t3;
                      return _regenerator().w(function (_context6) {
                        while (1) switch (_context6.p = _context6.n) {
                          case 0:
                            initial = _step2.value;
                            auth = rows.find(function (r) {
                              return r.key === 'portal16:auth:' + initial.scope;
                            });
                            if (!(!auth || auth.disabled || !auth.token || auth.actor_id !== initial.actor_id)) {
                              _context6.n = 1;
                              break;
                            }
                            return _context6.a(2, 0);
                          case 1:
                            _context6.p = 1;
                            api = new URL(auth.api);
                            if (!(api.origin !== self.location.origin || api.href.replace(/\/$/, '') !== P16C.api.replace(/\/$/, ''))) {
                              _context6.n = 2;
                              break;
                            }
                            return _context6.a(2, 0);
                          case 2:
                            _context6.n = 4;
                            break;
                          case 3:
                            _context6.p = 3;
                            _t2 = _context6.v;
                            return _context6.a(2, 0);
                          case 4:
                            _context6.n = 5;
                            return p16ClaimRow(initial.key);
                          case 5:
                            row = _context6.v;
                            if (row) {
                              _context6.n = 6;
                              break;
                            }
                            return _context6.a(2, 0);
                          case 6:
                            _context6.p = 6;
                            if (!paths[row.kind]) throw Object.assign(new Error('عملیات صف پورتال شناخته‌شده نیست.'), { status: 400 });
                            if (checked.has(initial.scope)) {
                              _context6.n = 11;
                              break;
                            }
                            _context6.n = 7;
                            return fetch(P16C.legacyApi.replace(/\/$/, '') + '/me', {
                              headers: {
                                'X-WSM-Athlete-Token': auth.token,
                                Authorization: 'Bearer ' + auth.token
                              },
                              cache: 'no-store',
                              credentials: 'omit'
                            });
                          case 7:
                            identity = _context6.v;
                            _context6.n = 8;
                            return p16ResponseData(identity);
                          case 8:
                            _data = _context6.v;
                            if (identity.ok) {
                              _context6.n = 9;
                              break;
                            }
                            throw Object.assign(new Error(_data.message || 'نشست پورتال معتبر نیست.'), {
                              status: identity.status
                            });
                          case 9:
                            if (!(Number(_data && _data.profile && _data.profile.id) !== Number(auth.actor_id))) {
                              _context6.n = 10;
                              break;
                            }
                            throw Object.assign(new Error('مالک صف و نشست متفاوت‌اند.'), {
                              status: 403
                            });
                          case 10:
                            checked.set(initial.scope, true);
                          case 11:
                            _context6.n = 12;
                            return fetch(api.href.replace(/\/$/, '') + paths[row.kind], {
                              method: 'POST',
                              headers: {
                                'Content-Type': 'application/json',
                                'X-WSM-Athlete-Token': auth.token,
                                Authorization: 'Bearer ' + auth.token
                              },
                              body: JSON.stringify(row.body),
                              cache: 'no-store',
                              credentials: 'omit'
                            });
                          case 12:
                            response = _context6.v;
                            _context6.n = 13;
                            return p16ResponseData(response);
                          case 13:
                            data = _context6.v;
                            if (response.ok || row.kind === 'supplement_dose' && response.status === 409 && ['dose_already_resolved', 'wsm_portal_dose_already_resolved'].includes(data.code)) {
                              _context6.n = 14;
                              break;
                            }
                            throw Object.assign(new Error(data.message || 'همگام‌سازی تأیید نشد.'), {
                              status: response.status
                            });
                          case 14:
                            row.status = 'done';
                            row.result = response.ok ? data : { idempotent: true, already_resolved: true };
                            row.error = '';
                            _context6.n = 16;
                            break;
                          case 15:
                            _context6.p = 15;
                            _t3 = _context6.v;
                            row.status = _t3.status >= 400 && _t3.status < 500 && ![408, 429].includes(_t3.status) || (_t3.status >= 500 || [408, 429].includes(_t3.status)) && Number(row.attempts || 0) >= 4 ? 'failed' : 'pending';
                            row.error = _t3.message || 'اتصال برقرار نشد.';
                          case 16:
                            row.updated_at = Date.now();
                            _context6.n = 17;
                            return p16Put(row);
                          case 17:
                            return _context6.a(2);
                        }
                      }, _loop, null, [[6, 15], [1, 3]]);
                    });
                    _iterator2.s();
                  case 3:
                    if ((_step2 = _iterator2.n()).done) {
                      _context7.n = 6;
                      break;
                    }
                    return _context7.d(_regeneratorValues(_loop()), 4);
                  case 4:
                    _ret = _context7.v;
                    if (!(_ret === 0)) {
                      _context7.n = 5;
                      break;
                    }
                    return _context7.a(3, 5);
                  case 5:
                    _context7.n = 3;
                    break;
                  case 6:
                    _context7.n = 8;
                    break;
                  case 7:
                    _context7.p = 7;
                    _t4 = _context7.v;
                    _iterator2.e(_t4);
                  case 8:
                    _context7.p = 8;
                    _iterator2.f();
                    return _context7.f(8);
                  case 9:
                    _context7.n = 10;
                    return p16Tell();
                  case 10:
                    return _context7.a(2);
                }
              }, _callee6, null, [[2, 7, 8, 9]]);
            }))();
            p16Running = p16Running.then(function (value) {
              p16Running = null;
              return value;
            }, function (error) {
              p16Running = null;
              throw error;
            });
            return _context8.a(2, p16Running);
        }
      }, _callee7);
    }));
    return function p16Run() {
      return _ref6.apply(this, arguments);
    };
  }();
let p16ReminderRunning=null;
async function p16RunSupplementReminders(){if(p16ReminderRunning)return p16ReminderRunning;p16ReminderRunning=(async()=>{
 const rows=await p16Records(),states=rows.filter(r=>r&&String(r.key||'').startsWith('portal16:supplement:state:')&&r.enabled===true&&r.module_enabled!==false&&rows.some(a=>a.key==='portal16:auth:'+r.scope&&!a.disabled&&a.token));
 const parts=new Intl.DateTimeFormat('en-CA',{timeZone:'Asia/Tehran',year:'numeric',month:'2-digit',day:'2-digit',hour:'2-digit',minute:'2-digit',hourCycle:'h23'}).formatToParts(new Date()),v=k=>(parts.find(p=>p.type===k)||{}).value||'00',date=v('year')+'-'+v('month')+'-'+v('day'),minute=Number(v('hour'))*60+Number(v('minute')),weekday=(new Date(date+'T12:00:00Z').getUTCDay()+1)%7;
 for(const state of states){let fired=Array.isArray(state.fired_keys)?state.fired_keys:[],stock=Array.isArray(state.stock_alerted_ids)?state.stock_alerted_ids:[];for(const schedule of Array.isArray(state.schedules)?state.schedules:[]){if(!schedule||schedule.enabled!==true)continue;
  const id=String(schedule.id||''),low=Number(schedule.inventory_qty)<Number(schedule.inventory_threshold),active=(String(schedule.active_from||'')===''||date>=schedule.active_from)&&(String(schedule.active_until||'')===''||date<=schedule.active_until);
  if(active&&!low&&stock.includes(id)){stock=stock.filter(x=>x!==id);state.stock_alerted_ids=stock;await p16Put(state);}
  if(active&&low&&!stock.includes(id)){await self.registration.showNotification('یادآور مکمل',{body:'موجودی مکمل شما در حال اتمام است',icon:P16C.assets&&P16C.assets[0],badge:P16C.assets&&P16C.assets[0],tag:'p16-supplement-stock-'+id,data:{kind:'stock',url:String(state.url||P16C.home)}});stock=[...stock,id];state.stock_alerted_ids=stock;await p16Put(state);}
  const expiry=String(schedule.expiry_date||''),expiryDays=expiry?Math.round((Date.parse(expiry+'T00:00:00Z')-Date.parse(date+'T00:00:00Z'))/86400000):null,expiryAlerts=Array.isArray(state.expiry_alerted_ids)?state.expiry_alerted_ids:[];if(active&&expiryDays!==null&&expiryDays<=30&&!expiryAlerts.includes(id+'|'+expiry)){await self.registration.showNotification('هشدار انقضای مکمل',{body:expiryDays<0?'تاریخ انقضای '+String(schedule.name||'مکمل')+' گذشته است.':'انقضای '+String(schedule.name||'مکمل')+' تا '+expiryDays+' روز دیگر است.',tag:'p16-supplement-expiry-'+id+'-'+expiry,icon:P16C.assets&&P16C.assets[0],badge:P16C.assets&&P16C.assets[0],data:{kind:'expiry',url:String(state.url||P16C.home)}});state.expiry_alerted_ids=[...expiryAlerts,id+'|'+expiry];await p16Put(state);}
  if(state.push_enabled)continue;if(!active)continue;
  if(!Array.isArray(schedule.days)||!schedule.days.includes(weekday))continue;let times=[];if(schedule.mode==='times'&&Array.isArray(schedule.times))times=schedule.times;else if(schedule.mode==='interval'){const a=String(schedule.start_time||'00:00').split(':').map(Number),step=Math.max(1,Math.min(168,Number(schedule.interval_hours)||24))*60,anchor=String(schedule.cycle_anchor||schedule.active_from||date),dayDelta=Math.floor((Date.parse(date+'T00:00:00Z')-Date.parse(anchor+'T00:00:00Z'))/86400000),start=(a[0]||0)*60+(a[1]||0);if(dayDelta>=0){const base=dayDelta*1440-start,rem=((base%step)+step)%step,first=(step-rem)%step;for(let n=first;n<1440;n+=step)if(dayDelta*1440+n-start>=0)times.push(('0'+Math.floor(n/60)).slice(-2)+':'+('0'+n%60).slice(-2));}}
  const due=times.map(String).filter(t=>{const a=t.split(':').map(Number);return a.length===2&&a[0]*60+a[1]<=minute;}).sort().pop();if(!due)continue;const key=id+'|'+date+' '+due;if(fired.includes(key))continue;
  await self.registration.showNotification('یادآور مکمل',{body:'وقت مصرف '+String(schedule.name||'مکمل')+' است',icon:P16C.assets&&P16C.assets[0],badge:P16C.assets&&P16C.assets[0],tag:'p16-supplement-'+key,actions:[{action:'taken',title:'مصرف کردم'},{action:'snooze',title:String(schedule.snooze_minutes||15)+' دقیقه تعویق'},{action:'skipped',title:'رد کردن'}],data:{kind:'supplement',schedule_id:id,dose_key:key,scheduled_at:date+' '+due,url:String(state.url||P16C.home)}});fired=[...fired,key].slice(-1000);state.fired_keys=fired;await p16Put(state);
 }}
 for(const snooze of rows.filter(r=>r&&String(r.key||'').startsWith('portal16:supplement:snooze:')&&r.enabled===true&&Number(r.next_due)<=Date.now())){const owner=states.find(s=>s.scope===snooze.scope&&!s.push_enabled),schedule=(owner&&owner.schedules||[]).find(s=>String(s.id)===String(snooze.schedule_id));if(!schedule)continue;await self.registration.showNotification('یادآور مکمل',{body:'وقت مصرف '+String(schedule.name||'مکمل')+' است',icon:P16C.assets&&P16C.assets[0],badge:P16C.assets&&P16C.assets[0],tag:'p16-supplement-snooze-'+String(snooze.dose_key||''),actions:[{action:'taken',title:'مصرف کردم'},{action:'snooze',title:String(schedule.snooze_minutes||15)+' دقیقه تعویق'},{action:'skipped',title:'رد کردن'}],data:{kind:'supplement',schedule_id:String(snooze.schedule_id||''),dose_key:String(snooze.dose_key||''),scheduled_at:String(snooze.scheduled_at||''),url:String(owner.url||P16C.home)}});snooze.enabled=false;await p16Put(snooze);}
})();try{return await p16ReminderRunning;}finally{p16ReminderRunning=null;}
}

self.addEventListener('push',event=>{event.waitUntil((async()=>{
 let data={};try{data=event.data?event.data.json():{};}catch(_){return;}
 if(!data||data.kind!=='supplement'||!Number.isInteger(Number(data.actor_id)))return;
 let rows;try{rows=await p16Records();}catch(_){return;}
 const auth=rows.find(r=>r&&String(r.key||'').startsWith('portal16:auth:')&&!r.disabled&&r.token&&Number(r.actor_id)===Number(data.actor_id));
 const state=auth&&rows.find(r=>r.key==='portal16:supplement:state:'+auth.scope&&r.enabled&&r.module_enabled!==false);if(!state)return;
 const item=(state.schedules||[]).find(s=>s.id===data.schedule_id&&s.enabled);if(!item)return;
 const key=String(data.dose_key||'');state.fired_keys=[...new Set([...(state.fired_keys||[]),key])].slice(-1000);await p16Put(state);
 const minutes=[5,10,15,30].includes(Number(data.snooze_minutes))?Number(data.snooze_minutes):10;
 await self.registration.showNotification('یادآور مکمل',{body:String(data.body||'زمان مصرف مکمل شما فرا رسیده است'),icon:P16C.assets&&P16C.assets[0],badge:P16C.assets&&P16C.assets[0],tag:'p16-push-'+key,actions:[{action:'taken',title:'مصرف کردم'},{action:'snooze',title:String(minutes)+' دقیقه تعویق'},{action:'skipped',title:'رد کردن'}],data:{kind:'supplement',actor_id:Number(data.actor_id),action_token:String(data.action_token||''),schedule_id:String(data.schedule_id||''),dose_key:key,scheduled_at:String(data.scheduled_at||''),url:P16C.home}});
})());});
async function p16PushAction(data,action){
 if(!Number.isInteger(Number(data.actor_id))||!['taken','snooze','skipped'].includes(action))return false;
 if(data.action_token){const root=P16C.api.replace(/\/portal\/?$/,'');const direct=await fetch(root+'/reminders/action',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action_token:String(data.action_token),dose_key:String(data.dose_key||''),action}),cache:'no-store',credentials:'omit'});return direct.ok;}
 const rows=await p16Records(),auth=rows.find(r=>r&&String(r.key||'').startsWith('portal16:auth:')&&!r.disabled&&r.token&&Number(r.actor_id)===Number(data.actor_id));if(!auth)return false;
 let api;try{api=new URL(auth.api);if(api.origin!==self.location.origin||api.href.replace(/\/$/,'')!==P16C.api.replace(/\/$/,''))return false;}catch(_){return false;}
 const p=new Intl.DateTimeFormat('en-CA',{timeZone:'Asia/Tehran',year:'numeric',month:'2-digit',day:'2-digit',hour:'2-digit',minute:'2-digit',hourCycle:'h23'}).formatToParts(new Date()),v=k=>(p.find(x=>x.type===k)||{}).value||'00';
 const body={uuid:crypto.randomUUID(),schedule_id:String(data.schedule_id||''),dose_key:String(data.dose_key||''),scheduled_at:String(data.scheduled_at||''),action,action_at:v('year')+'-'+v('month')+'-'+v('day')+' '+v('hour')+':'+v('minute')};
 const r=await fetch(api.href.replace(/\/$/,'')+'/supplement/dose',{method:'POST',headers:{'Content-Type':'application/json','X-WSM-Athlete-Token':auth.token},body:JSON.stringify(body),cache:'no-store',credentials:'omit'});return r.ok;
}

  self.addEventListener('periodicsync', function (event) {
    if (event && event.tag === 'wsm-portal-supplement') event.waitUntil(p16RunSupplementReminders());
  });
self.addEventListener('notificationclick',event=>{const notification=event.notification,data=notification&&notification.data&&typeof notification.data==='object'?notification.data:{},action=String(event.action||'open');notification&&notification.close();event.waitUntil((async()=>{if(data.actor_id&&['taken','snooze','skipped'].includes(action)){try{if(await p16PushAction(data,action))return;}catch(_){}}let url=new URL(P16C.home);try{const requested=new URL(String(data.url||P16C.home),self.location.origin);if(requested.origin===url.origin&&requested.pathname.indexOf(new URL(P16C.home).pathname)===0)url=requested;}catch(_){}const scopePath=new URL(P16C.home).pathname,windows=await self.clients.matchAll({type:'window',includeUncontrolled:true}),target=windows.find(c=>{try{const u=new URL(c.url);return u.origin===url.origin&&u.pathname.indexOf(scopePath)===0;}catch(_){return false;}});if(data.kind==='supplement'&&['taken','snooze','skipped'].includes(action)){const payload={schedule_id:String(data.schedule_id||''),dose_key:String(data.dose_key||''),scheduled_at:String(data.scheduled_at||''),action};if(target){target.postMessage({type:'P16_SUPPLEMENT_ACTION',payload});await target.focus();return;}url.searchParams.set('p16_supplement_action',action);url.searchParams.set('p16_supplement_schedule',payload.schedule_id);url.searchParams.set('p16_supplement_key',payload.dose_key);url.searchParams.set('p16_supplement_at',payload.scheduled_at);}if(target)await target.focus();else if(self.clients.openWindow)await self.clients.openWindow(url.href);})());});
} else {
  var appShellUrls = function appShellUrls() {
    var scope = self.registration && self.registration.scope ? self.registration.scope : self.location.href;
    return APP_SHELL_PATHS.map(function (path) {
      return new URL(path, scope).href;
    });
  };
  var precacheAppShell = /*#__PURE__*/function () {
    var _ref13 = _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee14() {
      var urls, cache, keys, previousNames, previousCache, refreshShellHtml, _t10;
      return _regenerator().w(function (_context16) {
        while (1) switch (_context16.n) {
          case 0:
            urls = appShellUrls();
            _context16.n = 1;
            return caches.open(CACHE_NAME);
          case 1:
            cache = _context16.v;
            _context16.n = 2;
            return caches.keys();
          case 2:
            keys = _context16.v;
            previousNames = keys.filter(function (name) {
              return name.indexOf('wsm-offline-shell-') === 0 && name !== CACHE_NAME;
            }).sort();
            if (!previousNames.length) {
              _context16.n = 4;
              break;
            }
            _context16.n = 3;
            return caches.open(previousNames[previousNames.length - 1]);
          case 3:
            _t10 = _context16.v;
            _context16.n = 5;
            break;
          case 4:
            _t10 = null;
          case 5:
            previousCache = _t10;
            refreshShellHtml = /\/(?:index|connect|desktop|club)\.html$|\/manifest\.json$|\/icon-(?:192|512)\.png$|\/settings-workspace\.js$/i;
            _context16.n = 6;
            return Promise.all(urls.map(/*#__PURE__*/function () {
              var _ref14 = _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee13(url) {
                var path, shouldRefresh, previous;
                return _regenerator().w(function (_context15) {
                  while (1) switch (_context15.n) {
                    case 0:
                      _context15.n = 1;
                      return cache.match(url);
                    case 1:
                      if (!_context15.v) {
                        _context15.n = 2;
                        break;
                      }
                      return _context15.a(2);
                    case 2:
                      path = new URL(url).pathname;
                      shouldRefresh = refreshShellHtml.test(path);
                      if (!(previousCache && !shouldRefresh)) {
                        _context15.n = 5;
                        break;
                      }
                      _context15.n = 3;
                      return previousCache.match(url);
                    case 3:
                      previous = _context15.v;
                      if (!previous) {
                        _context15.n = 5;
                        break;
                      }
                      _context15.n = 4;
                      return cache.put(url, previous);
                    case 4:
                      return _context15.a(2);
                    case 5:
                      _context15.n = 6;
                      return cache.add(shouldRefresh ? new Request(url, {cache: 'reload'}) : url);
                    case 6:
                      return _context15.a(2);
                  }
                }, _callee13);
              }));
              return function (_x7) {
                return _ref14.apply(this, arguments);
              };
            }()));
          case 6:
            return _context16.a(2);
        }
      }, _callee14);
    }));
    return function precacheAppShell() {
      return _ref13.apply(this, arguments);
    };
  }();
  var openLocalDatabase = function openLocalDatabase() {
    return new Promise(function (resolve, reject) {
      if (!self.indexedDB) {
        reject(new Error('IndexedDB is not available in the Service Worker.'));
        return;
      }
      var request;
      try {
        // Open the existing database without specifying a version. The Worker
        // never creates stores, indexes, or a database-version migration.
        request = self.indexedDB.open(DB_NAME);
      } catch (error) {
        reject(error);
        return;
      }
      request.onupgradeneeded = function (event) {
        var database = event.target.result;
        if (!database.objectStoreNames.contains('settings') || !database.objectStoreNames.contains('sync_queue')) {
          try {
            event.target.transaction.abort();
          } catch (abortError) {}
          return;
        }
        try {
          if (!event.target.transaction.objectStore('sync_queue').indexNames.contains('status')) event.target.transaction.abort();
        } catch (error) {
          try {
            event.target.transaction.abort();
          } catch (abortError) {}
        }
      };
      request.onerror = function () {
        reject(request.error || new Error('Unable to open the existing WSM local database.'));
      };
      request.onsuccess = function () {
        var database = request.result;
        if (!database.objectStoreNames.contains('settings') || !database.objectStoreNames.contains('sync_queue')) {
          database.close();
          reject(new Error('The existing WSM database is missing required stores.'));
          return;
        }
        try {
          if (!database.transaction('sync_queue', 'readonly').objectStore('sync_queue').indexNames.contains('status')) {
            database.close();
            reject(new Error('The existing WSM database is missing the sync_queue status index.'));
            return;
          }
        } catch (error) {
          database.close();
          reject(error || new Error('The existing WSM database cannot read the sync_queue status index.'));
          return;
        }
        database.onversionchange = function () {
          database.close();
        };
        resolve(database);
      };
    });
  };
  var readRecord = function readRecord(database, storeName, key) {
    return new Promise(function (resolve, reject) {
      var transaction;
      var request;
      try {
        transaction = database.transaction(storeName, 'readonly');
        request = transaction.objectStore(storeName).get(key);
      } catch (error) {
        reject(error);
        return;
      }
      request.onsuccess = function () {
        resolve(typeof request.result === 'undefined' ? null : request.result);
      };
      request.onerror = function () {
        reject(request.error || new Error('IndexedDB read failed.'));
      };
      transaction.onabort = function () {
        reject(transaction.error || new Error('IndexedDB read was aborted.'));
      };
    });
  };
  var readAllRecords = function readAllRecords(database, storeName) {
    return new Promise(function (resolve, reject) {
      var transaction;
      var request;
      try {
        transaction = database.transaction(storeName, 'readonly');
        request = transaction.objectStore(storeName).getAll();
      } catch (error) {
        reject(error);
        return;
      }
      request.onsuccess = function () {
        resolve(Array.isArray(request.result) ? request.result : []);
      };
      request.onerror = function () {
        reject(request.error || new Error('IndexedDB list read failed.'));
      };
      transaction.onabort = function () {
        reject(transaction.error || new Error('IndexedDB list read was aborted.'));
      };
    });
  };
  var readRecordsByIndexValues = function readRecordsByIndexValues(database, storeName, indexName, keys) {
    return new Promise(function (resolve, reject) {
      var transaction;
      var records = [];
      var failed = false;
      function fail(error) {
        if (failed) return;
        failed = true;
        reject(error || new Error('IndexedDB indexed cursor read failed.'));
      }
      try {
        transaction = database.transaction(storeName, 'readonly');
        var index = transaction.objectStore(storeName).index(indexName);
        (Array.isArray(keys) ? keys : []).forEach(function (key) {
          var request = index.openCursor(key);
          request.onsuccess = function () {
            var cursor = request.result;
            if (!cursor) return;
            records.push(cursor.value);
            cursor.continue();
          };
          request.onerror = function () {
            fail(request.error);
          };
        });
      } catch (error) {
        fail(error);
        return;
      }
      transaction.oncomplete = function () {
        if (!failed) resolve(records);
      };
      transaction.onerror = function () {
        fail(transaction.error || new Error('IndexedDB indexed cursor transaction failed.'));
      };
      transaction.onabort = function () {
        fail(transaction.error || new Error('IndexedDB indexed cursor transaction was aborted.'));
      };
    });
  };
  var readRecordsByIndex = function readRecordsByIndex(database, storeName, indexName, key) {
    return readRecordsByIndexValues(database, storeName, indexName, [key]);
  };
  var saveSetting = function saveSetting(database, record) {
    return new Promise(function (resolve, reject) {
      var transaction;
      try {
        transaction = database.transaction('settings', 'readwrite');
        transaction.objectStore('settings').put(record);
      } catch (error) {
        reject(error);
        return;
      }
      transaction.oncomplete = function () {
        resolve(true);
      };
      transaction.onerror = function () {
        reject(transaction.error || new Error('IndexedDB setting write failed.'));
      };
      transaction.onabort = function () {
        reject(transaction.error || new Error('IndexedDB setting write was aborted.'));
      };
    });
  };
  var backgroundQueueActionMatchesMember = function backgroundQueueActionMatchesMember(record, memberUUID) {
    var action = String(record && record.action_type || '').toUpperCase();
    if (['CREATE_MEMBER', 'CREATE_MEMBERSHIP', 'CREATE_SALE'].indexOf(action) < 0) return false;
    if (['pending', 'processing', 'failed'].indexOf(String(record && record.status || '').toLowerCase()) < 0) return false;
    var payload = parseQueuePayload(record) || {};
    return String(payload.member_uuid || payload.uuid || '') === String(memberUUID || '');
  };
  var backgroundPendingPosSaleDebt = function backgroundPendingPosSaleDebt(queueRows, memberUUID) {
    return (Array.isArray(queueRows) ? queueRows : []).reduce(function (sum, record) {
      if (!backgroundQueueActionMatchesMember(record, memberUUID) || String(record.action_type || '').toUpperCase() !== 'CREATE_SALE') return sum;
      var payload = parseQueuePayload(record) || {};
      var method = String(payload.method || payload.payment_method || '').toLowerCase();
      if (method !== 'member_debt' && !payload.is_member_debt) return sum;
      var amount = Number(payload.total || payload.amount || 0);
      return sum + (Number.isFinite(amount) && amount > 0 ? amount : 0);
    }, 0);
  };
  var backgroundPendingMembershipDebt = function backgroundPendingMembershipDebt(member) {
    return (Array.isArray(member && member.pending_memberships) ? member.pending_memberships : []).reduce(function (sum, item) {
      if (String(item && item.sync_status || 'pending') === 'cancelled') return sum;
      var amount = Number(item && item.balance_due || 0);
      return sum + (Number.isFinite(amount) && amount > 0 ? amount : 0);
    }, 0);
  };
  var applyBackgroundServerDebtSnapshot = function applyBackgroundServerDebtSnapshot(member, syncResult, queueRows, memberUUID) {
    var membershipDebt = Number(syncResult && syncResult.member_balance_due);
    if (Number.isFinite(membershipDebt)) member.balance_due = Math.max(0, membershipDebt) + backgroundPendingMembershipDebt(member);
    var posDebt = Number(syncResult && syncResult.member_pos_debt_due);
    if (Number.isFinite(posDebt)) member.pos_debt_due = Math.max(0, posDebt) + backgroundPendingPosSaleDebt(queueRows, memberUUID);else if (!Number.isFinite(Number(member.pos_debt_due))) member.pos_debt_due = backgroundPendingPosSaleDebt(queueRows, memberUUID);
    member.total_debt_due = Math.max(0, Number(member.balance_due || 0)) + Math.max(0, Number(member.pos_debt_due || 0));
  };
  var applyBackgroundMemberSyncState = function applyBackgroundMemberSyncState(member, queueRows, memberUUID) {
    var memberQueue = (Array.isArray(queueRows) ? queueRows : []).filter(function (record) {
      return backgroundQueueActionMatchesMember(record, memberUUID);
    });
    var hasFailed = memberQueue.some(function (record) {
      return String(record.status || '').toLowerCase() === 'failed';
    });
    member.sync_status = hasFailed ? 'failed' : member.local_only || memberQueue.length > 0 ? 'pending' : 'synced';
    if (member.sync_status === 'synced') {
      member.synced_at = Date.now();
      delete member.failed_at;
    } else if (hasFailed) {
      member.failed_at = Date.now();
    }
  };
  var withBackgroundMemberSnapshot = function withBackgroundMemberSnapshot(queueStore, memberStore, memberUUID, memberId, callback) {
    var queueRowsRequest = queueStore.getAll();
    queueRowsRequest.onsuccess = function () {
      var queueRows = Array.isArray(queueRowsRequest.result) ? queueRowsRequest.result : [];
      if (memberUUID) {
        var memberRequest = memberStore.get(memberUUID);
        memberRequest.onsuccess = function () {
          callback(memberRequest.result || null, queueRows);
        };
        return;
      }
      if (Number(memberId) > 0) {
        var memberRowsRequest = memberStore.getAll();
        memberRowsRequest.onsuccess = function () {
          var memberRows = Array.isArray(memberRowsRequest.result) ? memberRowsRequest.result : [];
          var target = memberRows.find(function (member) {
            return Number(member.remote_id || member.member_id || member.id || 0) === Number(memberId);
          }) || null;
          callback(target, queueRows);
        };
      }
    };
  };
  var writeQueueItem = function writeQueueItem(database, queueId, expectedOwner, updates, deleteRecord) {
    return new Promise(function (resolve, reject) {
      var transaction;
      var updated = false;
      try {
        transaction = database.transaction(['sync_queue', 'members'], 'readwrite');
        var store = transaction.objectStore('sync_queue');
        var memberStore = transaction.objectStore('members');
        var request = store.get(queueId);
        request.onsuccess = function () {
          var record = request.result;
          if (!record || String(record.status || '').toLowerCase() !== 'processing' || record.processing_owner !== expectedOwner) return;
          if (deleteRecord === true) {
            store.delete(queueId);
            var action = String(record.action_type || '').toUpperCase();
            var payload = parseQueuePayload(record) || {};
            var syncResult = updates && updates.sync_result && _typeof(updates.sync_result) === 'object' ? updates.sync_result : {};
            var now = Date.now();
            if (action === 'CREATE_MEMBER') {
              var memberUUID = String(payload.member_uuid || payload.uuid || '');
              var serverId = Number(syncResult.id || syncResult.member_id || 0);
              if (memberUUID) {
                withBackgroundMemberSnapshot(store, memberStore, memberUUID, serverId, function (member, queueRows) {
                  if (!member) return;
                  var hasServerId = Number.isSafeInteger(serverId) && serverId > 0;
                  var nextMember = Object.assign({}, member, {
                    local_only: hasServerId ? false : !!member.local_only,
                    sync_linked: hasServerId ? true : !!member.sync_linked,
                    updated_at: now
                  });
                  if (hasServerId) {
                    nextMember.id = serverId;
                    nextMember.remote_id = serverId;
                    nextMember.member_id = serverId;
                    delete nextMember.failed_at;
                  }
                  if (syncResult.member_code) nextMember.member_code = String(syncResult.member_code);
                  applyBackgroundMemberSyncState(nextMember, queueRows, memberUUID);
                  memberStore.put(nextMember);
                });
              }
            } else if (action === 'CREATE_MEMBERSHIP') {
              var targetUUID = String(payload.member_uuid || '');
              var targetId = Number(syncResult.member_id || payload.member_id || 0);
              var membershipUUID = String(payload.membership_uuid || syncResult.membership_uuid || '');
              withBackgroundMemberSnapshot(store, memberStore, targetUUID, targetId, function (member, queueRows) {
                if (!member) return;
                member.pending_memberships = (Array.isArray(member.pending_memberships) ? member.pending_memberships : []).filter(function (item) {
                  return String(item && item.membership_uuid || '') !== membershipUUID;
                });
                if (Number.isSafeInteger(targetId) && targetId > 0) {
                  member.id = targetId;
                  member.remote_id = targetId;
                  member.member_id = targetId;
                  member.local_only = false;
                  member.sync_linked = true;
                }
                applyBackgroundServerDebtSnapshot(member, syncResult, queueRows, targetUUID || String(member.member_uuid || member.uuid || ''));
                if (syncResult.membership && _typeof(syncResult.membership) === 'object' && String(syncResult.membership.status || '') === 'active') member.membership = syncResult.membership;
                member.updated_at = now;
                applyBackgroundMemberSyncState(member, queueRows, targetUUID || String(member.member_uuid || member.uuid || ''));
                memberStore.put(member);
              });
            } else if (action === 'CREATE_SALE') {
              var saleMemberUUID = String(payload.member_uuid || '');
              var saleMemberId = Number(syncResult.member_id || payload.member_id || 0);
              if (saleMemberUUID || saleMemberId > 0) {
                withBackgroundMemberSnapshot(store, memberStore, saleMemberUUID, saleMemberId, function (member, queueRows) {
                  if (!member) return;
                  if (Number.isSafeInteger(saleMemberId) && saleMemberId > 0) {
                    member.id = saleMemberId;
                    member.remote_id = saleMemberId;
                    member.member_id = saleMemberId;
                    member.local_only = false;
                    member.sync_linked = true;
                  }
                  var stateUUID = saleMemberUUID || String(member.member_uuid || member.uuid || '');
                  applyBackgroundServerDebtSnapshot(member, syncResult, queueRows, stateUUID);
                  member.updated_at = now;
                  applyBackgroundMemberSyncState(member, queueRows, stateUUID);
                  memberStore.put(member);
                });
              }
            }
            updated = true;
            return;
          }
          var next = Object.assign({}, record, updates || {}, {
            id: queueId,
            updated_at: Date.now()
          });
          if (next.status !== 'pending' && next.status !== 'failed') next.status = 'pending';
          delete next.processing_at;
          delete next.processing_started_at;
          delete next.processing_owner;
          store.put(next);
          if (String(record.action_type || '').toUpperCase() === 'CREATE_MEMBERSHIP') {
            var updateMembershipPreview = function updateMembershipPreview(member) {
              if (!member || !membershipUUIDForPreview) return;
              var previews = Array.isArray(member.pending_memberships) ? member.pending_memberships.slice() : [];
              var previewIndex = previews.findIndex(function (item) {
                return String(item && item.membership_uuid || '') === membershipUUIDForPreview;
              });
              if (previewIndex < 0) return;
              previews[previewIndex] = Object.assign({}, previews[previewIndex], {
                sync_status: String(next.status || 'pending'),
                sync_error: String(next.error_message || next.last_error || '').slice(0, 1000),
                updated_at: Date.now()
              });
              member.pending_memberships = previews;
              member.updated_at = Date.now();
              memberStore.put(member);
            };
            var payloadForPreview = parseQueuePayload(record) || {};
            var membershipUUIDForPreview = String(payloadForPreview.membership_uuid || '');
            var memberUUIDForPreview = String(payloadForPreview.member_uuid || '');
            var targetMemberIdForPreview = Number(payloadForPreview.member_id || 0);
            if (memberUUIDForPreview) {
              var previewMemberRequest = memberStore.get(memberUUIDForPreview);
              previewMemberRequest.onsuccess = function () {
                updateMembershipPreview(previewMemberRequest.result);
              };
            } else if (targetMemberIdForPreview > 0) {
              var previewMemberRowsRequest = memberStore.getAll();
              previewMemberRowsRequest.onsuccess = function () {
                var rows = Array.isArray(previewMemberRowsRequest.result) ? previewMemberRowsRequest.result : [];
                updateMembershipPreview(rows.find(function (member) {
                  return Number(member.remote_id || member.member_id || member.id || 0) === targetMemberIdForPreview;
                }) || null);
              };
            }
          }
          updated = true;
        };
      } catch (error) {
        reject(error);
        return;
      }
      transaction.oncomplete = function () {
        resolve(updated);
      };
      transaction.onerror = function () {
        reject(transaction.error || new Error('IndexedDB queue update failed.'));
      };
      transaction.onabort = function () {
        reject(transaction.error || new Error('IndexedDB queue update was aborted.'));
      };
    });
  };
  var updateProcessingQueueItem = function updateProcessingQueueItem(database, queueId, owner, updates) {
    return new Promise(function (resolve, reject) {
      var transaction;
      var updatedRecord = null;
      try {
        transaction = database.transaction('sync_queue', 'readwrite');
        var store = transaction.objectStore('sync_queue');
        var request = store.get(queueId);
        request.onsuccess = function () {
          var record = request.result;
          if (!record || String(record.status || '').toLowerCase() !== 'processing' || record.processing_owner !== owner) return;
          updatedRecord = Object.assign({}, record, updates || {}, {
            id: queueId,
            status: 'processing',
            processing_owner: owner
          });
          store.put(updatedRecord);
        };
      } catch (error) {
        reject(error);
        return;
      }
      transaction.oncomplete = function () {
        resolve(updatedRecord);
      };
      transaction.onerror = function () {
        reject(transaction.error || new Error('IndexedDB queue update failed.'));
      };
      transaction.onabort = function () {
        reject(transaction.error || new Error('IndexedDB queue update was aborted.'));
      };
    });
  };
  var claimQueueItem = function claimQueueItem(database, queueId, owner) {
    return new Promise(function (resolve, reject) {
      var transaction;
      var claimed = null;
      try {
        transaction = database.transaction('sync_queue', 'readwrite');
        var store = transaction.objectStore('sync_queue');
        var request = store.get(queueId);
        request.onsuccess = function () {
          var record = request.result;
          if (!record || String(record.status || '').toLowerCase() !== 'pending') return;
          claimed = Object.assign({}, record, {
            status: 'processing',
            processing_at: Date.now(),
            processing_owner: owner,
            updated_at: Date.now()
          });
          if (String(record.action_type || '').toUpperCase() === 'CREATE_MEMBERSHIP') {
            var membershipPayload = parseQueuePayload(record) || {};
            membershipPayload.server_membership_may_exist = true;
            claimed.payload = JSON.stringify(membershipPayload);
          }
          store.put(claimed);
        };
      } catch (error) {
        reject(error);
        return;
      }
      transaction.oncomplete = function () {
        resolve(claimed);
      };
      transaction.onerror = function () {
        reject(transaction.error || new Error('IndexedDB queue claim failed.'));
      };
      transaction.onabort = function () {
        reject(transaction.error || new Error('IndexedDB queue claim was aborted.'));
      };
    });
  };
  var numericTime = function numericTime(value) {
    var numeric = Number(value);
    if (Number.isFinite(numeric) && numeric > 0) return numeric;
    var parsed = Date.parse(String(value || ''));
    return Number.isFinite(parsed) ? parsed : 0;
  };
  var recoverStaleProcessing = /*#__PURE__*/function () {
    var _ref15 = _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee15(database) {
      var records, recovered, now, index, record, started, changed;
      return _regenerator().w(function (_context17) {
        while (1) switch (_context17.n) {
          case 0:
            _context17.n = 1;
            return readRecordsByIndex(database, 'sync_queue', 'status', 'processing');
          case 1:
            records = _context17.v;
            recovered = 0;
            now = Date.now();
            index = 0;
          case 2:
            if (!(index < records.length)) {
              _context17.n = 7;
              break;
            }
            record = records[index];
            if (!(!record || String(record.status || '').toLowerCase() !== 'processing')) {
              _context17.n = 3;
              break;
            }
            return _context17.a(3, 6);
          case 3:
            started = numericTime(record.processing_at || record.processing_started_at || record.updated_at || record.created_at);
            if (!(now - started < PROCESSING_STALE_MS)) {
              _context17.n = 4;
              break;
            }
            return _context17.a(3, 6);
          case 4:
            _context17.n = 5;
            return new Promise(function (resolve, reject) {
              var transaction;
              var didChange = false;
              try {
                transaction = database.transaction('sync_queue', 'readwrite');
                var store = transaction.objectStore('sync_queue');
                var request = store.get(String(record.id || ''));
                request.onsuccess = function () {
                  var current = request.result;
                  if (!current || String(current.status || '').toLowerCase() !== 'processing' || current.processing_owner !== record.processing_owner) return;
                  var currentStarted = numericTime(current.processing_at || current.processing_started_at || current.updated_at || current.created_at);
                  if (Date.now() - currentStarted < PROCESSING_STALE_MS) return;
                  var next = Object.assign({}, current, {
                    status: 'pending',
                    updated_at: Date.now(),
                    recovered_at: Date.now()
                  });
                  delete next.processing_at;
                  delete next.processing_started_at;
                  delete next.processing_owner;
                  store.put(next);
                  didChange = true;
                };
              } catch (error) {
                reject(error);
                return;
              }
              transaction.oncomplete = function () {
                resolve(didChange);
              };
              transaction.onerror = function () {
                reject(transaction.error || new Error('IndexedDB stale-row recovery failed.'));
              };
              transaction.onabort = function () {
                reject(transaction.error || new Error('IndexedDB stale-row recovery was aborted.'));
              };
            });
          case 5:
            changed = _context17.v;
            if (changed) recovered++;
          case 6:
            index++;
            _context17.n = 2;
            break;
          case 7:
            return _context17.a(2, recovered);
        }
      }, _callee15);
    }));
    return function recoverStaleProcessing(_x8) {
      return _ref15.apply(this, arguments);
    };
  }();
  var appendWorkerLog = function appendWorkerLog(database, details) {
    details = details && _typeof(details) === 'object' ? details : {};
    return new Promise(function (resolve, reject) {
      var transaction;
      try {
        transaction = database.transaction('settings', 'readwrite');
        var store = transaction.objectStore('settings');
        var request = store.get(LOG_SETTING_KEY);
        request.onsuccess = function () {
          var current = request.result;
          var events = current && Array.isArray(current.events) ? current.events.slice() : [];
          var entry = {
            at: Date.now(),
            type: String(details.type || 'background_sync').slice(0, 60),
            message: String(details.message || '').slice(0, 500)
          };
          if (details.queue_id) entry.queue_id = String(details.queue_id).slice(0, 80);
          if (Number(details.http_status) > 0) entry.http_status = Number(details.http_status);
          if (Number.isFinite(Number(details.count))) entry.count = Number(details.count);
          if (Array.isArray(details.product_ids)) entry.product_ids = details.product_ids.map(Number).filter(Number.isFinite).slice(0, 50);
          if (details.stock_conflict) entry.stock_conflict = true;
          events.push(entry);
          store.put({
            key: LOG_SETTING_KEY,
            events: events.slice(-50),
            updated_at: Date.now()
          });
        };
      } catch (error) {
        reject(error);
        return;
      }
      transaction.oncomplete = function () {
        resolve(true);
      };
      transaction.onerror = function () {
        reject(transaction.error || new Error('Background sync log write failed.'));
      };
      transaction.onabort = function () {
        reject(transaction.error || new Error('Background sync log write was aborted.'));
      };
    });
  };
  var safeLog = function safeLog(database, details) {
    return appendWorkerLog(database, details).catch(function () {
      return false;
    });
  };
  var createNonce = function createNonce() {
    var bytes = new Uint8Array(24);
    self.crypto.getRandomValues(bytes);
    var result = '';
    for (var index = 0; index < bytes.length; index++) result += bytes[index].toString(16).padStart(2, '0');
    return result;
  };
  var bytesToHex = function bytesToHex(bytes) {
    var result = '';
    for (var index = 0; index < bytes.length; index++) result += bytes[index].toString(16).padStart(2, '0');
    return result;
  };
  var sha256Hex = /*#__PURE__*/function () {
    var _ref16 = _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee16(text) {
      var bytes, digest;
      return _regenerator().w(function (_context18) {
        while (1) switch (_context18.n) {
          case 0:
            bytes = new TextEncoder().encode(text);
            _context18.n = 1;
            return self.crypto.subtle.digest('SHA-256', bytes);
          case 1:
            digest = _context18.v;
            return _context18.a(2, bytesToHex(new Uint8Array(digest)));
        }
      }, _callee16);
    }));
    return function sha256Hex(_x9) {
      return _ref16.apply(this, arguments);
    };
  }();
  var hmacSha256Hex = /*#__PURE__*/function () {
    var _ref17 = _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee17(secret, message) {
      var encoder, key, signature;
      return _regenerator().w(function (_context19) {
        while (1) switch (_context19.n) {
          case 0:
            encoder = new TextEncoder();
            _context19.n = 1;
            return self.crypto.subtle.importKey('raw', encoder.encode(secret), {
              name: 'HMAC',
              hash: 'SHA-256'
            }, false, ['sign']);
          case 1:
            key = _context19.v;
            _context19.n = 2;
            return self.crypto.subtle.sign('HMAC', key, encoder.encode(message));
          case 2:
            signature = _context19.v;
            return _context19.a(2, bytesToHex(new Uint8Array(signature)));
        }
      }, _callee17);
    }));
    return function hmacSha256Hex(_x0, _x1) {
      return _ref17.apply(this, arguments);
    };
  }();
  var endpointFor = function endpointFor(auth, route) {
    var apiBase = String(auth.api_base || '');
    if (!apiBase) throw new Error('Background Sync API base is missing.');
    if (apiBase.charAt(apiBase.length - 1) !== '/') apiBase += '/';
    var endpoint = new URL(apiBase + route, self.location.href);
    if (endpoint.origin !== self.location.origin) throw new Error('Background Sync refuses to send device credentials cross-origin.');
    return endpoint.href;
  };
  var signedSyncHeaders = /*#__PURE__*/function () {
    var _ref18 = _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee18(auth, body) {
      var timestamp, nonce, bodyHash, canonical, signature;
      return _regenerator().w(function (_context20) {
        while (1) switch (_context20.n) {
          case 0:
            if (!(!self.crypto || !self.crypto.subtle)) {
              _context20.n = 1;
              break;
            }
            throw new Error('Web Crypto is unavailable for signed Background Sync.');
          case 1:
            timestamp = String(Math.floor(Date.now() / 1000));
            nonce = createNonce();
            _context20.n = 2;
            return sha256Hex(body);
          case 2:
            bodyHash = _context20.v;
            canonical = 'POST\n/wsm/v1/sync/bulk\n' + timestamp + '\n' + nonce + '\n' + bodyHash;
            _context20.n = 3;
            return hmacSha256Hex(String(auth.signing_key || ''), canonical);
          case 3:
            signature = _context20.v;
            return _context20.a(2, {
              Accept: 'application/json',
              'Content-Type': 'application/json',
              Authorization: 'Bearer ' + String(auth.access_token || ''),
              'X-WSM-Token': String(auth.access_token || ''),
              'X-WSM-Timestamp': timestamp,
              'X-WSM-Nonce': nonce,
              'X-WSM-Signature': signature
            });
        }
      }, _callee18);
    }));
    return function signedSyncHeaders(_x10, _x11) {
      return _ref18.apply(this, arguments);
    };
  }();
  var signedSyncGetHeaders = /*#__PURE__*/function () {
    var _ref19 = _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee19(auth, route) {
      var timestamp, nonce, bodyHash, canonicalRoute, canonical, signature;
      return _regenerator().w(function (_context21) {
        while (1) switch (_context21.n) {
          case 0:
            if (!(!self.crypto || !self.crypto.subtle)) {
              _context21.n = 1;
              break;
            }
            throw new Error('Web Crypto is unavailable for signed periodic sync.');
          case 1:
            timestamp = String(Math.floor(Date.now() / 1000));
            nonce = createNonce();
            _context21.n = 2;
            return sha256Hex('');
          case 2:
            bodyHash = _context21.v;
            canonicalRoute = '/wsm/v1/' + String(route || '').replace(/^\/+/, '').split(/[?#]/)[0];
            canonical = 'GET\n' + canonicalRoute + '\n' + timestamp + '\n' + nonce + '\n' + bodyHash;
            _context21.n = 3;
            return hmacSha256Hex(String(auth.signing_key || ''), canonical);
          case 3:
            signature = _context21.v;
            return _context21.a(2, {
              Accept: 'application/json',
              Authorization: 'Bearer ' + String(auth.access_token || ''),
              'X-WSM-Token': String(auth.access_token || ''),
              'X-WSM-Timestamp': timestamp,
              'X-WSM-Nonce': nonce,
              'X-WSM-Signature': signature
            });
        }
      }, _callee19);
    }));
    return function signedSyncGetHeaders(_x12, _x13) {
      return _ref19.apply(this, arguments);
    };
  }();
  var refreshBackgroundAuth = /*#__PURE__*/function () {
    var _ref20 = _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee20(database, auth) {
      var response, text, controller, timeout, data, _t11;
      return _regenerator().w(function (_context22) {
        while (1) switch (_context22.p = _context22.n) {
          case 0:
            if (auth.refresh_token) {
              _context22.n = 1;
              break;
            }
            return _context22.a(2, false);
          case 1:
            controller = typeof AbortController === 'function' ? new AbortController() : null;
            timeout = controller ? setTimeout(function () {
              controller.abort();
            }, AUTH_REFRESH_TIMEOUT_MS) : 0;
            _context22.p = 2;
            _context22.n = 3;
            return fetch(endpointFor(auth, 'refresh'), {
              method: 'POST',
              headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json'
              },
              body: JSON.stringify({
                refresh_token: String(auth.refresh_token)
              }),
              credentials: 'same-origin',
              cache: 'no-store',
              signal: controller ? controller.signal : undefined
            });
          case 3:
            response = _context22.v;
            _context22.n = 4;
            return response.text();
          case 4:
            text = _context22.v;
            _context22.n = 6;
            break;
          case 5:
            _context22.p = 5;
            _t11 = _context22.v;
            return _context22.a(2, false);
          case 6:
            _context22.p = 6;
            if (timeout) clearTimeout(timeout);
            return _context22.f(6);
          case 7:
            data = null;
            try {
              data = text ? JSON.parse(text) : null;
            } catch (error) {}
            if (!(!response.ok || !data || !(data.token || data.access_token))) {
              _context22.n = 8;
              break;
            }
            return _context22.a(2, false);
          case 8:
            auth.access_token = String(data.token || data.access_token);
            if (data.refresh_token) auth.refresh_token = String(data.refresh_token);
            if (data.device_id) auth.device_id = String(data.device_id);
            auth.disabled = false;
            auth.updated_at = Date.now();
            _context22.n = 9;
            return saveSetting(database, Object.assign({}, auth, {
              key: AUTH_SETTING_KEY
            }));
          case 9:
            _context22.n = 10;
            return notifyClients({
              type: 'WSM_SW_AUTH_UPDATED',
              access_token: auth.access_token,
              refresh_token: auth.refresh_token || '',
              device_id: auth.device_id || '',
              signing_key: auth.signing_key || ''
            });
          case 10:
            return _context22.a(2, true);
        }
      }, _callee20, null, [[2, 5, 6, 7]]);
    }));
    return function refreshBackgroundAuth(_x14, _x15) {
      return _ref20.apply(this, arguments);
    };
  }();
  var parseQueuePayload = function parseQueuePayload(record) {
    if (record && record.payload && _typeof(record.payload) === 'object' && !Array.isArray(record.payload)) return record.payload;
    if (record && typeof record.payload === 'string') {
      try {
        var payload = JSON.parse(record.payload);
        return payload && _typeof(payload) === 'object' && !Array.isArray(payload) ? payload : null;
      } catch (error) {}
    }
    return null;
  };
  var queueMemberUUID = function queueMemberUUID(record) {
    var payload = parseQueuePayload(record) || {};
    return String(payload.member_uuid || payload.uuid || '');
  };
  var isIndexedCreatedAt = function isIndexedCreatedAt(value) {
    if (typeof value === 'number') return Number.isFinite(value);
    if (typeof value === 'string') return value.length > 0;
    return value instanceof Date && Number.isFinite(value.getTime());
  }; // One readonly transaction supplies a bounded, oldest-first pending page plus
  // the minimal active CREATE_MEMBER dependency map. This avoids retaining every
  // sale payload in memory and prevents a dependent sale overtaking its member.
  var readBackgroundQueuePage = function readBackgroundQueuePage(database, limit) {
    return new Promise(function (resolve, reject) {
      var transaction, store, statusIndex, createdAtIndex;
      var records = [],
        dependencies = new Map(),
        selectedParentIds = new Set(),
        seenIds = new Set();
      var cap = Number(limit);
      cap = Number.isFinite(cap) && cap >= 0 ? Math.floor(cap) : MAX_BACKGROUND_ITEMS;
      if (cap === 0) {
        resolve({
          records: records,
          dependencies: dependencies
        });
        return;
      }
      var failed = false,
        remainingStatusCursors = 0;
      function fail(error) {
        if (failed) return;
        failed = true;
        reject(error || new Error('IndexedDB background queue page failed.'));
      }
      function memberDependencyState(uuid) {
        var state = dependencies.get(uuid);
        if (!state) {
          state = {
            activeIds: new Set(),
            pendingIds: new Set(),
            nonPendingIds: new Set()
          };
          dependencies.set(uuid, state);
        }
        return state;
      }
      function recordId(record) {
        return String(record && (record.id || record.queue_id) || '').trim();
      }
      function dependentIsEligible(record) {
        var action = String(record && record.action_type || '').toUpperCase();
        if (action !== 'CREATE_MEMBERSHIP' && action !== 'CREATE_SALE') return true;
        var payload = parseQueuePayload(record) || {};
        var uuid = String(payload.member_uuid || '');
        if (!uuid) return Number(payload.member_id || 0) > 0 || isWalkInPosSyncSale(record, payload);
        var state = dependencies.get(uuid);
        if (!state || !state.activeIds.size) return true;
        if (state.nonPendingIds.size) return false;
        var pendingIds = Array.from(state.pendingIds);
        return pendingIds.length > 0 && pendingIds.every(function (id) {
          return selectedParentIds.has(id);
        });
      }
      function consider(record, allowMissingCreatedAt) {
        if (!record || String(record.status || '').toLowerCase() !== 'pending') return false;
        if (allowMissingCreatedAt && isIndexedCreatedAt(record.created_at)) return false;
        var id = recordId(record);
        if (!id || seenIds.has(id) || !dependentIsEligible(record)) return false;
        seenIds.add(id);
        records.push(record);
        if (String(record.action_type || '').toUpperCase() === 'CREATE_MEMBER') selectedParentIds.add(id);
        return true;
      }
      function beginMissingMemberFallback() {
        if (records.length >= cap) return;
        var request;
        try {
          request = statusIndex.openCursor('pending');
        } catch (error) {
          fail(error);
          return;
        }
        request.onsuccess = function () {
          var cursor = request.result;
          if (!cursor) {
            beginMissingOtherFallback();
            return;
          }
          var record = cursor.value;
          if (String(record && record.action_type || '').toUpperCase() === 'CREATE_MEMBER') consider(record, true);
          if (records.length < cap) cursor.continue();
        };
        request.onerror = function () {
          fail(request.error);
        };
      }
      function beginMissingOtherFallback() {
        if (records.length >= cap) return;
        var request;
        try {
          request = statusIndex.openCursor('pending');
        } catch (error) {
          fail(error);
          return;
        }
        request.onsuccess = function () {
          var cursor = request.result;
          if (!cursor) return;
          var record = cursor.value;
          if (String(record && record.action_type || '').toUpperCase() !== 'CREATE_MEMBER') consider(record, true);
          if (records.length < cap) cursor.continue();
        };
        request.onerror = function () {
          fail(request.error);
        };
      }
      function beginCreatedAtCursor() {
        var request;
        try {
          request = createdAtIndex.openCursor();
        } catch (error) {
          fail(error);
          return;
        }
        request.onsuccess = function () {
          var cursor = request.result;
          if (!cursor) {
            beginMissingMemberFallback();
            return;
          }
          consider(cursor.value, false);
          if (records.length < cap) cursor.continue();
        };
        request.onerror = function () {
          fail(request.error);
        };
      }
      try {
        transaction = database.transaction('sync_queue', 'readonly');
        store = transaction.objectStore('sync_queue');
        statusIndex = store.index('status');
        createdAtIndex = store.index('created_at');
        var statuses = ['pending', 'processing', 'failed'];
        remainingStatusCursors = statuses.length;
        statuses.forEach(function (status) {
          var request = statusIndex.openCursor(status);
          request.onsuccess = function () {
            var cursor = request.result;
            if (cursor) {
              var record = cursor.value;
              if (String(record && record.action_type || '').toUpperCase() === 'CREATE_MEMBER') {
                var uuid = queueMemberUUID(record),
                  id = recordId(record);
                if (uuid && id) {
                  var state = memberDependencyState(uuid);
                  state.activeIds.add(id);
                  if (status === 'pending') state.pendingIds.add(id);else state.nonPendingIds.add(id);
                }
              }
              cursor.continue();
              return;
            }
            remainingStatusCursors--;
            if (remainingStatusCursors === 0 && !failed) beginCreatedAtCursor();
          };
          request.onerror = function () {
            fail(request.error);
          };
        });
      } catch (error) {
        fail(error);
        return;
      }
      transaction.oncomplete = function () {
        if (!failed) resolve({
          records: records,
          dependencies: dependencies
        });
      };
      transaction.onerror = function () {
        fail(transaction.error || new Error('IndexedDB background queue page transaction failed.'));
      };
      transaction.onabort = function () {
        fail(transaction.error || new Error('IndexedDB background queue page transaction was aborted.'));
      };
    });
  };
  var countRecordsByIndex = function countRecordsByIndex(database, storeName, indexName, key) {
    return new Promise(function (resolve, reject) {
      var transaction,
        request,
        count = 0;
      try {
        transaction = database.transaction(storeName, 'readonly');
        request = transaction.objectStore(storeName).index(indexName).count(key);
        request.onsuccess = function () {
          count = Number(request.result) || 0;
        };
        request.onerror = function () {
          reject(request.error || new Error('IndexedDB indexed count failed.'));
        };
      } catch (error) {
        reject(error);
        return;
      }
      transaction.oncomplete = function () {
        resolve(count);
      };
      transaction.onerror = function () {
        reject(transaction.error || new Error('IndexedDB indexed count transaction failed.'));
      };
      transaction.onabort = function () {
        reject(transaction.error || new Error('IndexedDB indexed count transaction was aborted.'));
      };
    });
  };
  var productIdsForRecord = function productIdsForRecord(record) {
    var payload = parseQueuePayload(record);
    var ids = [];
    function add(value) {
      var number = Number(value);
      if (Number.isFinite(number) && number > 0 && ids.indexOf(number) === -1) ids.push(number);
    }
    if (!payload) return ids;
    if (Array.isArray(payload.items)) {
      payload.items.forEach(function (item) {
        if (item && _typeof(item) === 'object') add(item.product_id || item.productId || item.remote_id || item.id);
      });
    }
    add(payload.product_id || payload.productId || payload.remote_id);
    return ids.slice(0, 50);
  };
  var isInventoryConflict = function isInventoryConflict(code, message) {
    var value = String(code || '').toLowerCase() + ' ' + String(message || '').toLowerCase();
    return String(code || '').toLowerCase() === 'wsm_pos_stock_shortage' || /(stock|out.?of.?stock|inventory|insufficient_stock|موجودی.{0,30}(کافی|کم)|کمبود موجودی)/i.test(value);
  };
  var classifyBackgroundResponse = function classifyBackgroundResponse(data, record) {
    if (!data || _typeof(data) !== 'object' || Array.isArray(data)) {
      return {
        kind: 'failed',
        error: 'پاسخ JSON سرور برای همگام‌سازی معتبر نیست.',
        code: 'wsm_sync_invalid_response',
        status: 200,
        serverError: true,
        retryable: true
      };
    }
    var queueId = String(record && (record.id || record.queue_id) || ''),
      outcomes = data.outcomes && _typeof(data.outcomes) === 'object' && !Array.isArray(data.outcomes) ? data.outcomes : null;
    var item = outcomes && outcomes[queueId] && _typeof(outcomes[queueId]) === 'object' ? outcomes[queueId] : null;
    if (item) {
      var itemStatus = String(item.status || '').toLowerCase();
      if (itemStatus === 'processed') return {
        kind: 'processed',
        data: item.data && _typeof(item.data) === 'object' ? item.data : null
      };
      if (itemStatus === 'duplicate') return {
        kind: 'duplicate',
        data: item.data && _typeof(item.data) === 'object' ? item.data : null
      };
      if (itemStatus === 'failed') {
        var itemCode = String(item.code || ''), itemHttpStatus = Number(item.http_status || 200) || 200;
        var itemError = String(item.message || data.message || 'سرور این آیتم همگام‌سازی را نپذیرفت.');
        var itemPermanentConflict = itemHttpStatus === 409 && ['wsm_sync_queue_id_conflict', 'wsm_sync_queue_device_conflict', 'wsm_sync_sms_outcome_unknown', 'wsm_sync_membership_member_conflict', 'wsm_sync_membership_overpay', 'wsm_club_membership_uuid_conflict', 'wsm_club_payment_uuid_conflict', 'wsm_club_payment_uuid_void'].indexOf(itemCode) >= 0;
        if (itemHttpStatus >= 500 || itemHttpStatus === 408 || itemHttpStatus === 429 || itemHttpStatus === 409 && !itemPermanentConflict) return { kind: 'pending', error: itemError, code: itemCode, status: itemHttpStatus, retry: true };
        return { kind: 'failed', error: itemError, code: itemCode, status: itemHttpStatus, serverError: false };
      }
    }
    var code = String(data.code || data.error && data.error.code || '');
    var message = String(data.message || 'سرور این آیتم همگام‌سازی را نپذیرفت.');
    if (data.success !== true) {
      return {
        kind: 'failed',
        error: message,
        code: code,
        status: 200,
        stockConflict: isInventoryConflict(code, message)
      };
    }
    var processed = Math.max(0, Number(data.processed) || 0);
    var failed = Math.max(0, Number(data.failed) || 0);
    var duplicates = Math.max(0, Number(data.duplicates_ignored) || 0);
    if (failed > 0) {
      var saleRejected = String(record.action_type || '').toUpperCase() === 'CREATE_SALE';
      return {
        kind: 'failed',
        error: message || 'پردازش آیتم در سرور ناموفق بود.',
        code: code,
        status: 200,
        stockConflict: isInventoryConflict(code, message) || saleRejected,
        probableStockConflict: saleRejected
      };
    }
    if (processed > 0) return {
      kind: 'processed',
      data: null
    };
    if (duplicates > 0) return {
      kind: 'duplicate',
      data: null
    };
    return {
      kind: 'pending',
      error: 'سرور نتیجهٔ این آیتم را تأیید نکرد.',
      code: 'wsm_sync_outcome_missing',
      status: 500,
      retry: true
    };
  };
  var postSyncItem = /*#__PURE__*/function () {
    var _ref21 = _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee21(database, auth, record) {
      var queueId, actionType, payload, parsed, serverItem, body, refreshed, headers, controller, timeout, response, responseText, data, serverError, permanentSettingsDenial, permanentConflict, classified, itemRetryError, _t12, _t13, _t14;
      return _regenerator().w(function (_context23) {
        while (1) switch (_context23.p = _context23.n) {
          case 0:
            queueId = String(record.id || record.queue_id || '').trim();
            actionType = String(record.action_type || '').trim().toUpperCase();
            if (/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i.test(queueId)) {
              _context23.n = 1;
              break;
            }
            return _context23.a(2, {
              kind: 'failed',
              error: 'شناسهٔ queue_id معتبر نیست.',
              code: 'wsm_sync_queue_id_invalid',
              status: 400
            });
          case 1:
            if (!(actionType !== 'CREATE_SALE' && actionType !== 'CREATE_MEMBER' && actionType !== 'CREATE_MEMBERSHIP' && actionType !== 'CREATE_MESSAGE' && actionType !== 'CHANGE_ORDER_STATUS' && actionType !== 'SEND_CLUB_SMS' && actionType !== 'UPDATE_USER' && actionType !== 'UPDATE_SETTINGS')) {
              _context23.n = 2;
              break;
            }
            return _context23.a(2, {
              kind: 'failed',
              error: 'نوع عملیات صف پشتیبانی نمی‌شود.',
              code: 'wsm_sync_action_invalid',
              status: 400
            });
          case 2:
            payload = typeof record.payload === 'string' ? record.payload : JSON.stringify(record.payload);
            _context23.p = 3;
            parsed = JSON.parse(payload);
            if (!(!parsed || _typeof(parsed) !== 'object' || Array.isArray(parsed))) {
              _context23.n = 4;
              break;
            }
            throw new Error('Invalid payload object.');
          case 4:
            _context23.n = 6;
            break;
          case 5:
            _context23.p = 5;
            _t12 = _context23.v;
            return _context23.a(2, {
              kind: 'failed',
              error: 'JSON payload صف همگام‌سازی معتبر نیست.',
              code: 'wsm_sync_payload_invalid',
              status: 400
            });
          case 6:
            serverItem = {
              queue_id: queueId,
              action_type: actionType,
              payload: payload
            };
            body = JSON.stringify({
              items: [serverItem]
            });
            refreshed = false;
          case 7:
            if (!true) {
              _context23.n = 19;
              break;
            }
            _context23.n = 8;
            return signedSyncHeaders(auth, body);
          case 8:
            headers = _context23.v;
            controller = typeof AbortController === 'function' ? new AbortController() : null;
            timeout = 0;
            if (controller) timeout = setTimeout(function () {
              controller.abort();
            }, REQUEST_TIMEOUT_MS);
            _context23.p = 9;
            _context23.n = 10;
            return fetch(endpointFor(auth, 'sync/bulk'), {
              method: 'POST',
              headers: headers,
              body: body,
              credentials: 'same-origin',
              cache: 'no-store',
              signal: controller ? controller.signal : undefined
            });
          case 10:
            response = _context23.v;
            _context23.n = 11;
            return response.text();
          case 11:
            responseText = _context23.v;
            _context23.n = 13;
            break;
          case 12:
            _context23.p = 12;
            _t13 = _context23.v;
            _t13.networkError = true;
            throw _t13;
          case 13:
            _context23.p = 13;
            if (timeout) clearTimeout(timeout);
            return _context23.f(13);
          case 14:
            data = null;
            try {
              data = responseText ? JSON.parse(responseText) : null;
            } catch (error) {}
            _t14 = response.status === 401 && !refreshed;
            if (!_t14) {
              _context23.n = 16;
              break;
            }
            _context23.n = 15;
            return refreshBackgroundAuth(database, auth);
          case 15:
            _t14 = _context23.v;
          case 16:
            if (!_t14) {
              _context23.n = 17;
              break;
            }
            refreshed = true;
            return _context23.a(3, 7);
          case 17:
            if (response.ok) {
              _context23.n = 18;
              break;
            }
            serverError = new Error(String(data && data.message || (response.status >= 500 ? 'خطای موقت سرور.' : 'درخواست همگام‌سازی رد شد.')));
            serverError.status = response.status;
            serverError.code = String(data && (data.code || data.error && data.error.code) || '');
            serverError.serverError = true;
            serverError.responseData = data;
            permanentSettingsDenial = String(record.action_type || '').toUpperCase() === 'UPDATE_SETTINGS' && response.status === 403 && ['wsm_sync_settings_forbidden', 'wsm_sync_settings_invalid', 'wsm_sync_settings_sensitive'].indexOf(serverError.code) >= 0;
            permanentConflict = response.status === 409 && ['wsm_sync_queue_id_conflict', 'wsm_sync_queue_device_conflict', 'wsm_sync_sms_outcome_unknown', 'wsm_sync_membership_member_conflict', 'wsm_sync_membership_overpay', 'wsm_club_membership_uuid_conflict', 'wsm_club_payment_uuid_conflict', 'wsm_club_payment_uuid_void'].indexOf(serverError.code) >= 0;
            if (response.status === 401 || response.status === 403 && !permanentSettingsDenial) serverError.blocked = true;else if (!permanentConflict && (response.status >= 500 || response.status === 408 || response.status === 429 || response.status === 409)) serverError.retryable = true;else serverError.retryable = false;
            throw serverError;
          case 18:
            classified = classifyBackgroundResponse(data, record);
            if (classified && (classified.kind === 'pending' && classified.retry || classified.serverError && classified.retryable)) {
              itemRetryError = new Error(String(classified.error || 'خطای موقت پردازش آیتم.'));
              itemRetryError.status = Number(classified.status) || 500;
              itemRetryError.code = String(classified.code || '');
              itemRetryError.serverError = true;
              itemRetryError.retryable = true;
              throw itemRetryError;
            }
            return _context23.a(2, classified);
          case 19:
            return _context23.a(2);
        }
      }, _callee21, null, [[9, 12, 13, 14], [3, 5]]);
    }));
    return function postSyncItem(_x16, _x17, _x18) {
      return _ref21.apply(this, arguments);
    };
  }();
  var notifyClients = /*#__PURE__*/function () {
    var _ref22 = _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee22(message) {
      var clients;
      return _regenerator().w(function (_context24) {
        while (1) switch (_context24.n) {
          case 0:
            _context24.n = 1;
            return self.clients.matchAll({
              type: 'window',
              includeUncontrolled: true
            });
          case 1:
            clients = _context24.v;
            clients.forEach(function (client) {
              client.postMessage(message);
            });
          case 2:
            return _context24.a(2);
        }
      }, _callee22);
    }));
    return function notifyClients(_x19) {
      return _ref22.apply(this, arguments);
    };
  }();
  var clearNamedIndexedDBStore = function clearNamedIndexedDBStore(databaseName, storeName) {
    return new Promise(function (resolve) {
      if (!self.indexedDB) {
        resolve(false);
        return;
      }
      var request;
      try {
        request = self.indexedDB.open(databaseName);
      } catch (error) {
        resolve(false);
        return;
      }
      request.onupgradeneeded = function (event) {
        var database = event.target.result;
        if (!database.objectStoreNames.contains(storeName)) {
          try {
            event.target.transaction.abort();
          } catch (abortError) {}
        }
      };
      request.onerror = function () {
        resolve(false);
      };
      request.onsuccess = function () {
        var database = request.result;
        if (!database.objectStoreNames.contains(storeName)) {
          database.close();
          resolve(false);
          return;
        }
        var transaction;
        try {
          transaction = database.transaction(storeName, 'readwrite');
          transaction.objectStore(storeName).clear();
        } catch (error) {
          database.close();
          resolve(false);
          return;
        }
        transaction.oncomplete = function () {
          database.close();
          resolve(true);
        };
        transaction.onerror = function () {
          database.close();
          resolve(false);
        };
        transaction.onabort = function () {
          database.close();
          resolve(false);
        };
      };
      request.onblocked = function () {
        resolve(false);
      };
    });
  };
  var invalidateBackgroundApiCaches = /*#__PURE__*/function () {
    var _ref23 = _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee23(database) {
      var cleared, _t15, _t16;
      return _regenerator().w(function (_context25) {
        while (1) switch (_context25.p = _context25.n) {
          case 0:
            cleared = false;
            _context25.p = 1;
            if (!(database && database.objectStoreNames.contains('api_cache'))) {
              _context25.n = 2;
              break;
            }
            _context25.n = 2;
            return new Promise(function (resolve) {
              var transaction;
              try {
                transaction = database.transaction('api_cache', 'readwrite');
                transaction.objectStore('api_cache').clear();
              } catch (error) {
                resolve(false);
                return;
              }
              transaction.oncomplete = function () {
                resolve(true);
              };
              transaction.onerror = function () {
                resolve(false);
              };
              transaction.onabort = function () {
                resolve(false);
              };
            }).then(function (result) {
              if (result) cleared = true;
            });
          case 2:
            _context25.n = 4;
            break;
          case 3:
            _context25.p = 3;
            _t15 = _context25.v;
          case 4:
            _context25.p = 4;
            _context25.n = 5;
            return clearNamedIndexedDBStore('WSM_API_SWR_DB', 'responses');
          case 5:
            if (!_context25.v) {
              _context25.n = 6;
              break;
            }
            cleared = true;
          case 6:
            _context25.n = 8;
            break;
          case 7:
            _context25.p = 7;
            _t16 = _context25.v;
          case 8:
            return _context25.a(2, cleared);
        }
      }, _callee23, null, [[4, 7], [1, 3]]);
    }));
    return function invalidateBackgroundApiCaches(_x20) {
      return _ref23.apply(this, arguments);
    };
  }();
  var registerAnotherBackgroundSync = /*#__PURE__*/function () {
    var _ref24 = _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee24() {
      var _t17;
      return _regenerator().w(function (_context26) {
        while (1) switch (_context26.p = _context26.n) {
          case 0:
            if (!(!self.registration || !self.registration.sync || typeof self.registration.sync.register !== 'function')) {
              _context26.n = 1;
              break;
            }
            return _context26.a(2, false);
          case 1:
            _context26.p = 1;
            _context26.n = 2;
            return self.registration.sync.register(SYNC_TAG);
          case 2:
            return _context26.a(2, true);
          case 3:
            _context26.p = 3;
            _t17 = _context26.v;
            return _context26.a(2, false);
        }
      }, _callee24, null, [[1, 3]]);
    }));
    return function registerAnotherBackgroundSync() {
      return _ref24.apply(this, arguments);
    };
  }();
  var isWalkInPosSyncSale = function isWalkInPosSyncSale(record, payload) {
    return String(record && record.action_type || '').toUpperCase() === 'CREATE_SALE' && !String(payload.member_uuid || '') && Number(payload.member_id || 0) === 0 && !String(payload.member_identifier || '').trim() && !payload.is_member_debt && ['cash', 'manual_card', 'bank_transfer'].includes(String(payload.method || payload.payment_method || 'cash'));
  };
  var membershipBackgroundDependencyReady = function membershipBackgroundDependencyReady(record, activeMemberDependencies) {
    var payload = parseQueuePayload(record) || {},
      memberUUID = String(payload.member_uuid || '');
    if (!memberUUID) return Number(payload.member_id || 0) > 0 || isWalkInPosSyncSale(record, payload);
    var dependency = activeMemberDependencies && activeMemberDependencies.get(memberUUID);
    return !dependency || dependency.activeIds.size === 0;
  };
  var releaseBackgroundMemberDependency = function releaseBackgroundMemberDependency(activeMemberDependencies, record) {
    if (String(record && record.action_type || '').toUpperCase() !== 'CREATE_MEMBER') return;
    var memberUUID = queueMemberUUID(record),
      queueId = String(record && (record.id || record.queue_id) || '').trim();
    if (!memberUUID || !queueId) return;
    var dependency = activeMemberDependencies && activeMemberDependencies.get(memberUUID);
    if (!dependency) return;
    dependency.activeIds.delete(queueId);
    dependency.pendingIds.delete(queueId);
    dependency.nonPendingIds.delete(queueId);
    if (!dependency.activeIds.size) activeMemberDependencies.delete(memberUUID);
  };
  var runBackgroundOutboxSync = /*#__PURE__*/function () {
    var _ref25 = _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee25(options) {
      var requestedQueueIds, database, counts, auth, recovered, queuePage, activeMemberDependencies, pending, targetedRecords, owner, networkRetryPending, processedCount, syncStartedAt, index, queued, queueId, dependencyAction, claimed, outcome, errorCount, errorMessage, persisted, stockConflict, deleted, failedMessage, isStockConflict, failure, savedFailed, productIds, pendingMessage, pendingSaved, cachesInvalidated, remaining, hasRunnablePage, mayScheduleAnother, _t18;
      return _regenerator().w(function (_context27) {
        while (1) switch (_context27.p = _context27.n) {
          case 0:
            options = options && _typeof(options) === 'object' ? options : {};
            requestedQueueIds = null;
            if (!Array.isArray(options.queue_ids)) {
              _context27.n = 1;
              break;
            }
            requestedQueueIds = new Set(options.queue_ids.map(function (id) {
              return String(id || '').trim();
            }).filter(Boolean).slice(0, MAX_BACKGROUND_ITEMS));
            if (requestedQueueIds.size) {
              _context27.n = 1;
              break;
            }
            return _context27.a(2, {
              synced: 0,
              failed: 0,
              pending: 0,
              auth_required: false,
              auth_blocked: false,
              stock_conflicts: []
            });
          case 1:
            _context27.n = 2;
            return openLocalDatabase();
          case 2:
            database = _context27.v;
            counts = {
              synced: 0,
              failed: 0,
              pending: 0,
              auth_required: false,
              auth_blocked: false,
              stock_conflicts: []
            };
            _context27.p = 3;
            _context27.n = 4;
            return readRecord(database, 'settings', AUTH_SETTING_KEY);
          case 4:
            auth = _context27.v;
            if (!(!auth || auth.disabled || !auth.access_token || !auth.signing_key || !auth.api_base)) {
              _context27.n = 6;
              break;
            }
            _context27.n = 5;
            return safeLog(database, {
              type: 'background_sync_skipped',
              message: 'توکن یا کلید امضای ذخیره‌شده برای Background Sync موجود نیست.'
            });
          case 5:
            return _context27.a(2, counts);
          case 6:
            _context27.n = 7;
            return recoverStaleProcessing(database);
          case 7:
            recovered = _context27.v;
            if (!(recovered > 0)) {
              _context27.n = 8;
              break;
            }
            _context27.n = 8;
            return safeLog(database, {
              type: 'processing_recovered',
              count: recovered,
              message: 'پردازش‌های قدیمی در Service Worker به صف انتظار بازگردانده شدند.'
            });
          case 8:
            _context27.n = 9;
            return safeLog(database, {
              type: 'background_sync_started',
              message: 'Background Sync صف آفلاین آغاز شد.'
            });
          case 9:
            _context27.n = 10;
            return notifyClients({
              type: 'WSM_SW_SYNC_STARTED'
            });
          case 10:
            // Keep only a bounded oldest-first page in memory. A same-origin Orders
            // page may request only its own CHANGE_ORDER_STATUS queue IDs; that
            // targeted path avoids making unrelated message/club actions runnable.
            queuePage = null, activeMemberDependencies = new Map(), pending = [];
            if (!requestedQueueIds) {
              _context27.n = 12;
              break;
            }
            _context27.n = 11;
            return Promise.all(Array.from(requestedQueueIds).map(function (queueId) {
              return readRecord(database, 'sync_queue', queueId);
            }));
          case 11:
            targetedRecords = _context27.v;
            pending = targetedRecords.filter(function (record) {
              return record && String(record.status || '').toLowerCase() === 'pending' && ['CHANGE_ORDER_STATUS', 'UPDATE_USER', 'UPDATE_SETTINGS'].includes(String(record.action_type || '').toUpperCase());
            });
            _context27.n = 14;
            break;
          case 12:
            _context27.n = 13;
            return readBackgroundQueuePage(database, MAX_BACKGROUND_ITEMS);
          case 13:
            queuePage = _context27.v;
            activeMemberDependencies = queuePage.dependencies;
            pending = queuePage.records;
          case 14:
            pending.sort(function (a, b) {
              var timeA = Number(a && a.created_at) || Date.parse(a && a.created_at) || 0;
              var timeB = Number(b && b.created_at) || Date.parse(b && b.created_at) || 0;
              if (timeA !== timeB) return timeA - timeB;
              var actionA = String(a && a.action_type || '').toUpperCase(),
                actionB = String(b && b.action_type || '').toUpperCase();
              var payloadA = parseQueuePayload(a) || {},
                payloadB = parseQueuePayload(b) || {};
              var uuidA = String(payloadA.member_uuid || payloadA.uuid || ''),
                uuidB = String(payloadB.member_uuid || payloadB.uuid || '');
              var dependencyPriority = {
                CREATE_MEMBER: 0,
                CREATE_MEMBERSHIP: 1,
                CREATE_SALE: 2
              };
              var priorityA = Object.prototype.hasOwnProperty.call(dependencyPriority, actionA) ? dependencyPriority[actionA] : 9;
              var priorityB = Object.prototype.hasOwnProperty.call(dependencyPriority, actionB) ? dependencyPriority[actionB] : 9;
              if (uuidA && uuidA === uuidB && priorityA !== priorityB) return priorityA - priorityB;
              return String(a && (a.id || a.queue_id) || '').localeCompare(String(b && (b.id || b.queue_id) || ''));
            });
            owner = 'sw-' + createNonce();
            networkRetryPending = false;
            processedCount = 0;
            syncStartedAt = Date.now();
            index = 0;
          case 15:
            if (!(index < pending.length && processedCount < MAX_BACKGROUND_ITEMS)) {
              _context27.n = 41;
              break;
            }
            if (!(Date.now() - syncStartedAt >= BACKGROUND_SYNC_TIME_BUDGET_MS)) {
              _context27.n = 16;
              break;
            }
            return _context27.a(3, 41);
          case 16:
            queued = pending[index];
            queueId = String(queued.id || queued.queue_id || '').trim();
            if (queueId) {
              _context27.n = 17;
              break;
            }
            return _context27.a(3, 40);
          case 17:
            dependencyAction = String(queued.action_type || '').toUpperCase();
            if (!((dependencyAction === 'CREATE_MEMBERSHIP' || dependencyAction === 'CREATE_SALE') && !membershipBackgroundDependencyReady(queued, activeMemberDependencies))) {
              _context27.n = 19;
              break;
            }
            counts.pending++;
            _context27.n = 18;
            return safeLog(database, {
              type: 'member_dependent_item_waiting',
              queue_id: queueId,
              message: dependencyAction === 'CREATE_MEMBERSHIP' ? 'ثبت عضویت تا تعیین تکلیف همگام‌سازی ورزشکار در صف ماند.' : 'فروش وابسته تا تعیین تکلیف همگام‌سازی ورزشکار در صف ماند.'
            });
          case 18:
            return _context27.a(3, 40);
          case 19:
            _context27.n = 20;
            return claimQueueItem(database, queueId, owner);
          case 20:
            claimed = _context27.v;
            if (claimed) {
              _context27.n = 21;
              break;
            }
            return _context27.a(3, 40);
          case 21:
            processedCount++;
            _context27.p = 22;
            _context27.n = 23;
            return postSyncItem(database, auth, claimed);
          case 23:
            outcome = _context27.v;
            _context27.n = 30;
            break;
          case 24:
            _context27.p = 24;
            _t18 = _context27.v;
            if (!_t18.blocked) {
              _context27.n = 25;
              break;
            }
            outcome = {
              kind: 'pending',
              error: _t18.message || 'احراز هویت/مجوز لازم است؛ آیتم در صف باقی ماند.',
              status: _t18.status || 0,
              blocked: true,
              auth_required: Number(_t18.status) === 401
            };
            _context27.n = 30;
            break;
          case 25:
            if (!(_t18.serverError || Number(_t18.status) > 0)) {
              _context27.n = 29;
              break;
            }
            errorCount = Math.max(0, Number(claimed.server_error_count) || 0) + 1;
            errorMessage = String(_t18.message || 'خطای پاسخ سرور.').slice(0, 1000);
            _context27.n = 26;
            return updateProcessingQueueItem(database, queueId, owner, {
              server_error_count: errorCount,
              last_server_error_at: Date.now(),
              last_error: errorMessage,
              last_error_code: String(_t18.code || '').slice(0, 120),
              last_http_status: Number(_t18.status) || 0
            });
          case 26:
            persisted = _context27.v;
            if (persisted) {
              _context27.n = 27;
              break;
            }
            outcome = {
              kind: 'pending',
              error: 'ذخیرهٔ وضعیت خطای سرور انجام نشد؛ آیتم در صف باقی ماند.',
              status: _t18.status || 0
            };
            _context27.n = 28;
            break;
          case 27:
            claimed.server_error_count = errorCount;
            stockConflict = isInventoryConflict(_t18.code, _t18.message);
            if (stockConflict) {
              outcome = {
                kind: 'failed',
                error: errorMessage,
                code: String(_t18.code || ''),
                status: Number(_t18.status) || 0,
                stockConflict: true
              };
            } else if (!_t18.retryable || errorCount > MAX_SERVER_RETRIES) {
              outcome = {
                kind: 'failed',
                error: errorCount > MAX_SERVER_RETRIES ? 'خطای سرور پس از بیش از سه تلاش مجدد؛ آیتم به صف خطا منتقل شد. ' + errorMessage : errorMessage,
                code: String(_t18.code || ''),
                status: Number(_t18.status) || 0
              };
            } else {
              outcome = {
                kind: 'pending',
                error: errorMessage,
                status: Number(_t18.status) || 0,
                retry: true
              };
            }
            _context27.n = 28;
            return safeLog(database, {
              type: 'server_error',
              queue_id: queueId,
              message: errorMessage,
              http_status: Number(_t18.status) || 0
            });
          case 28:
            _context27.n = 30;
            break;
          case 29:
            outcome = {
              kind: 'pending',
              error: _t18.message || 'خطای شبکه؛ آیتم در صف باقی ماند.',
              networkError: true
            };
          case 30:
            if (!(outcome.kind === 'processed' || outcome.kind === 'duplicate')) {
              _context27.n = 33;
              break;
            }
            _context27.n = 31;
            return writeQueueItem(database, queueId, owner, {
              sync_result: outcome.data && _typeof(outcome.data) === 'object' ? outcome.data : {}
            }, true);
          case 31:
            deleted = _context27.v;
            if (!deleted) {
              _context27.n = 32;
              break;
            }
            counts.synced++;
            releaseBackgroundMemberDependency(activeMemberDependencies, claimed);
            _context27.n = 32;
            return safeLog(database, {
              type: 'background_item_synced',
              queue_id: queueId,
              message: outcome.kind === 'duplicate' ? 'سرور این queue_id را قبلاً پردازش کرده بود.' : 'آیتم با Background Sync همگام شد.'
            });
          case 32:
            return _context27.a(3, 40);
          case 33:
            if (!(outcome.kind === 'failed')) {
              _context27.n = 37;
              break;
            }
            failedMessage = String(outcome.error || 'پردازش آیتم در سرور ناموفق بود.').slice(0, 2000);
            isStockConflict = !!outcome.stockConflict || isInventoryConflict(outcome.code, outcome.error);
            failure = {
              status: 'failed',
              queue_id: String(claimed.queue_id || queueId),
              error_message: failedMessage,
              last_error: failedMessage,
              error_code: String(outcome.code || claimed.last_error_code || '').slice(0, 120),
              http_status: Number(outcome.status || claimed.last_http_status || 0) || 0,
              stock_conflict: isStockConflict,
              failed_at: Date.now(),
              updated_at: Date.now()
            };
            _context27.n = 34;
            return writeQueueItem(database, queueId, owner, failure, false);
          case 34:
            savedFailed = _context27.v;
            if (!savedFailed) {
              _context27.n = 36;
              break;
            }
            counts.failed++;
            productIds = isStockConflict ? productIdsForRecord(claimed) : [];
            _context27.n = 35;
            return safeLog(database, {
              type: isStockConflict ? 'stock_conflict' : 'background_item_failed',
              queue_id: queueId,
              message: failedMessage,
              http_status: Number(outcome.status || 0),
              product_ids: productIds,
              stock_conflict: isStockConflict
            });
          case 35:
            if (isStockConflict) counts.stock_conflicts.push({
              queue_id: queueId,
              product_ids: productIds,
              message: failedMessage,
              stock_conflict: true
            });
          case 36:
            return _context27.a(3, 40);
          case 37:
            pendingMessage = String(outcome.error || 'اتصال موقتاً در دسترس نیست؛ آیتم در صف باقی ماند.').slice(0, 1000);
            _context27.n = 38;
            return writeQueueItem(database, queueId, owner, {
              status: 'pending',
              last_error: pendingMessage,
              last_attempt_at: Date.now(),
              updated_at: Date.now()
            }, false);
          case 38:
            pendingSaved = _context27.v;
            if (!pendingSaved) {
              _context27.n = 39;
              break;
            }
            counts.pending++;
            if (outcome.blocked || outcome.auth_required || Number(outcome.status) === 401) counts.auth_blocked = true;
            if (outcome.auth_required || Number(outcome.status) === 401) counts.auth_required = true;
            _context27.n = 39;
            return safeLog(database, {
              type: outcome.networkError ? 'network_error' : 'background_item_pending',
              queue_id: queueId,
              message: pendingMessage,
              http_status: Number(outcome.status || 0)
            });
          case 39:
            if (!(outcome.retry || outcome.networkError)) {
              _context27.n = 40;
              break;
            }
            networkRetryPending = true;
            return _context27.a(3, 41);
          case 40:
            index++;
            _context27.n = 15;
            break;
          case 41:
            if (!(counts.synced > 0)) {
              _context27.n = 43;
              break;
            }
            _context27.n = 42;
            return invalidateBackgroundApiCaches(database);
          case 42:
            cachesInvalidated = _context27.v;
            if (cachesInvalidated) {
              _context27.n = 43;
              break;
            }
            _context27.n = 43;
            return safeLog(database, {
              type: 'api_cache_invalidation_deferred',
              message: 'پاکسازی کش پس از Background Sync کامل نشد؛ در اولین اجرای برنامه دوباره تلاش می‌شود.'
            });
          case 43:
            _context27.n = 44;
            return countRecordsByIndex(database, 'sync_queue', 'status', 'pending');
          case 44:
            remaining = _context27.v;
            _context27.n = 45;
            return safeLog(database, {
              type: 'background_sync_finished',
              count: counts.synced,
              message: 'Background Sync پایان یافت؛ ' + counts.synced + ' موفق، ' + counts.failed + ' خطا، ' + remaining + ' در انتظار.'
            });
          case 45:
            // Don't wake the device repeatedly when every remaining item is blocked
            // on a failed/processing parent. The foreground/manual path can retry it.
            hasRunnablePage = processedCount > 0;
            mayScheduleAnother = !requestedQueueIds;
            if (!networkRetryPending) {
              _context27.n = 49;
              break;
            }
            if (!(mayScheduleAnother && remaining > 0 && hasRunnablePage && !counts.auth_blocked)) {
              _context27.n = 46;
              break;
            }
            _context27.n = 46;
            return registerAnotherBackgroundSync();
          case 46:
            _context27.n = 47;
            return notifyClients({
              type: 'WSM_SW_SYNC_COMPLETE',
              counts: counts,
              pending: remaining
            });
          case 47:
            if (!requestedQueueIds) {
              _context27.n = 48;
              break;
            }
            return _context27.a(2, counts);
          case 48:
            throw new Error('Background Sync paused after a retryable network/server response.');
          case 49:
            if (!(mayScheduleAnother && remaining > 0 && hasRunnablePage && !counts.auth_blocked)) {
              _context27.n = 50;
              break;
            }
            _context27.n = 50;
            return registerAnotherBackgroundSync();
          case 50:
            _context27.n = 51;
            return notifyClients({
              type: 'WSM_SW_SYNC_COMPLETE',
              counts: counts,
              pending: remaining
            });
          case 51:
            return _context27.a(2, counts);
          case 52:
            _context27.p = 52;
            database.close();
            return _context27.f(52);
          case 53:
            return _context27.a(2);
        }
      }, _callee25, null, [[22, 24], [3,, 52, 53]]);
    }));
    return function runBackgroundOutboxSync(_x21) {
      return _ref25.apply(this, arguments);
    };
  }();
  var runOrderStatusSyncFromPage = /*#__PURE__*/function () {
    var _ref26 = _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee26(queueIds) {
      var ids, message, database, _t19, _t20;
      return _regenerator().w(function (_context28) {
        while (1) switch (_context28.p = _context28.n) {
          case 0:
            ids = Array.isArray(queueIds) ? queueIds.map(function (id) {
              return String(id || '').trim();
            }).filter(Boolean).slice(0, MAX_BACKGROUND_ITEMS) : [];
            if (ids.length) {
              _context28.n = 1;
              break;
            }
            return _context28.a(2);
          case 1:
            _context28.p = 1;
            _context28.n = 2;
            return runBackgroundOutboxSync({
              queue_ids: ids
            });
          case 2:
            return _context28.a(2, _context28.v);
          case 3:
            _context28.p = 3;
            _t19 = _context28.v;
            message = String(_t19 && _t19.message || 'Order status background sync failed.').slice(0, 500);
            _context28.p = 4;
            _context28.n = 5;
            return openLocalDatabase();
          case 5:
            database = _context28.v;
            _context28.n = 6;
            return safeLog(database, {
              type: 'order_status_sync_error',
              message: message
            });
          case 6:
            database.close();
            _context28.n = 8;
            break;
          case 7:
            _context28.p = 7;
            _t20 = _context28.v;
          case 8:
            _context28.n = 9;
            return notifyClients({
              type: 'WSM_SW_SYNC_COMPLETE',
              error: true,
              message: message
            });
          case 9:
            return _context28.a(2);
        }
      }, _callee26, null, [[4, 7], [1, 3]]);
    }));
    return function runOrderStatusSyncFromPage(_x22) {
      return _ref26.apply(this, arguments);
    };
  }();
  var fetchPeriodicSyncDelta = /*#__PURE__*/function () {
    var _ref28 = _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee28(database, auth, lastSync) {
      var merged, offset, pageSyncTime, firstPage, pageNumber, endpoint, pageData, attempt, response, controller, timeout, text, data, failure, watermark, nextOffset, _t22, _t23, _t24, _t25, _t26;
      return _regenerator().w(function (_context30) {
        while (1) switch (_context30.p = _context30.n) {
          case 0:
            merged = {
              products: [],
              members: [],
              deleted_ids: [],
              settings: null,
              settings_updated_at: 0,
              sync_time: 0
            };
            offset = 0;
            pageSyncTime = null;
            firstPage = true;
            pageNumber = 0;
          case 1:
            if (!(pageNumber < 1000)) {
              _context30.n = 24;
              break;
            }
            endpoint = new URL(endpointFor(auth, 'sync/pull'), self.location.href);
            endpoint.searchParams.set('last_sync', String(lastSync));
            endpoint.searchParams.set('offset', String(offset));
            if (pageSyncTime !== null) endpoint.searchParams.set('sync_time', String(pageSyncTime));
            pageData = null;
            attempt = 0;
          case 2:
            if (!(attempt < 2)) {
              _context30.n = 16;
              break;
            }
            controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
            timeout = null;
            if (controller) timeout = setTimeout(function () {
              controller.abort();
            }, REQUEST_TIMEOUT_MS);
            _context30.p = 3;
            _t22 = fetch;
            _t23 = endpoint.href;
            _context30.n = 4;
            return signedSyncGetHeaders(auth, 'sync/pull');
          case 4:
            _t24 = _context30.v;
            _t25 = controller ? controller.signal : undefined;
            _context30.n = 5;
            return _t22(_t23, {
              method: 'GET',
              headers: _t24,
              credentials: 'same-origin',
              cache: 'no-store',
              signal: _t25
            });
          case 5:
            response = _context30.v;
          case 6:
            _context30.p = 6;
            if (timeout) clearTimeout(timeout);
            return _context30.f(6);
          case 7:
            _t26 = response.status === 401 && attempt === 0;
            if (!_t26) {
              _context30.n = 9;
              break;
            }
            _context30.n = 8;
            return refreshBackgroundAuth(database, auth);
          case 8:
            _t26 = _context30.v;
          case 9:
            if (!_t26) {
              _context30.n = 10;
              break;
            }
            return _context30.a(3, 15);
          case 10:
            _context30.n = 11;
            return response.text();
          case 11:
            text = _context30.v;
            data = null;
            try {
              data = text ? JSON.parse(text) : null;
            } catch (error) {}
            if (response.ok) {
              _context30.n = 12;
              break;
            }
            failure = new Error(data && data.message ? String(data.message) : 'Periodic signed Delta Sync returned HTTP ' + response.status + '.');
            failure.status = response.status;
            throw failure;
          case 12:
            if (!(!data || _typeof(data) !== 'object' || !Array.isArray(data.products) || !Array.isArray(data.members) || !Array.isArray(data.deleted_ids))) {
              _context30.n = 13;
              break;
            }
            throw new Error('Periodic signed Delta Sync returned an invalid page.');
          case 13:
            if (!(text.length > 5 * 1024 * 1024)) {
              _context30.n = 14;
              break;
            }
            throw new Error('Periodic Delta Sync page exceeded the 5 MB safety limit.');
          case 14:
            pageData = data;
            return _context30.a(3, 16);
          case 15:
            attempt++;
            _context30.n = 2;
            break;
          case 16:
            if (pageData) {
              _context30.n = 17;
              break;
            }
            throw new Error('Periodic Delta Sync could not refresh its authentication token.');
          case 17:
            watermark = Number(pageData.sync_time);
            if (!(!Number.isSafeInteger(watermark) || watermark < 0)) {
              _context30.n = 18;
              break;
            }
            throw new Error('Periodic Delta Sync returned an invalid watermark.');
          case 18:
            if (!firstPage) {
              _context30.n = 19;
              break;
            }
            merged.members = pageData.members;
            merged.deleted_ids = pageData.deleted_ids;
            merged.settings = pageData.settings;
            merged.settings_updated_at = Number(pageData.settings_updated_at) || 0;
            merged.sync_time = watermark;
            firstPage = false;
            _context30.n = 20;
            break;
          case 19:
            if (!(watermark !== merged.sync_time)) {
              _context30.n = 20;
              break;
            }
            throw new Error('Periodic Delta Sync watermark changed between pages.');
          case 20:
            merged.products.push.apply(merged.products, pageData.products);
            if (!(pageData.has_more_products !== true)) {
              _context30.n = 21;
              break;
            }
            return _context30.a(2, merged);
          case 21:
            nextOffset = Number(pageData.next_offset);
            if (!(!Number.isSafeInteger(nextOffset) || nextOffset <= offset || nextOffset - offset > 100)) {
              _context30.n = 22;
              break;
            }
            throw new Error('Periodic Delta Sync returned an invalid next offset.');
          case 22:
            offset = nextOffset;
            pageSyncTime = watermark;
          case 23:
            pageNumber++;
            _context30.n = 1;
            break;
          case 24:
            throw new Error('Periodic Delta Sync exceeded the safe page limit; the watermark was not advanced.');
          case 25:
            return _context30.a(2);
        }
      }, _callee28, null, [[3,, 6, 7]]);
    }));
    return function fetchPeriodicSyncDelta(_x24, _x25, _x26) {
      return _ref28.apply(this, arguments);
    };
  }();
  var runPeriodicInventorySync = /*#__PURE__*/function () {
    var _ref29 = _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee29() {
      var database, pending, watermarkRecord, lastSync, auth, data, pendingDelta;
      return _regenerator().w(function (_context31) {
        while (1) switch (_context31.p = _context31.n) {
          case 0:
            _context31.n = 1;
            return openLocalDatabase();
          case 1:
            database = _context31.v;
            _context31.p = 2;
            _context31.n = 3;
            return readRecord(database, 'settings', PENDING_DELTA_KEY);
          case 3:
            pending = _context31.v;
            if (!(pending && pending.data)) {
              _context31.n = 5;
              break;
            }
            _context31.n = 4;
            return safeLog(database, {
              type: 'periodic_inventory_skipped',
              message: 'تغییرات دوره‌ای قبلی تا اعمال‌شدن در اپ حفظ شدند.'
            });
          case 4:
            return _context31.a(2, {
              skipped: 'pending-delta'
            });
          case 5:
            _context31.n = 6;
            return readRecord(database, 'settings', LAST_SYNC_WATERMARK_KEY);
          case 6:
            watermarkRecord = _context31.v;
            lastSync = Number(watermarkRecord && (watermarkRecord.value || watermarkRecord.last_sync || watermarkRecord.data)) || 0;
            if (!(!Number.isSafeInteger(lastSync) || lastSync < 1)) {
              _context31.n = 8;
              break;
            }
            _context31.n = 7;
            return safeLog(database, {
              type: 'periodic_inventory_skipped',
              message: 'همگام‌سازی دوره‌ای تا ثبت نخستین watermark در اپ آغاز نمی‌شود.'
            });
          case 7:
            return _context31.a(2, {
              skipped: 'no-watermark'
            });
          case 8:
            _context31.n = 9;
            return readRecord(database, 'settings', AUTH_SETTING_KEY);
          case 9:
            auth = _context31.v;
            if (!(!auth || auth.disabled || !auth.access_token || !auth.signing_key || !auth.api_base)) {
              _context31.n = 11;
              break;
            }
            _context31.n = 10;
            return safeLog(database, {
              type: 'periodic_inventory_skipped',
              message: 'اطلاعات امضای دستگاه برای دریافت دوره‌ای موجود نیست.'
            });
          case 10:
            return _context31.a(2, {
              skipped: 'no-auth'
            });
          case 11:
            _context31.n = 12;
            return fetchPeriodicSyncDelta(database, auth, lastSync);
          case 12:
            data = _context31.v;
            pendingDelta = {
              key: PENDING_DELTA_KEY,
              last_sync: lastSync,
              sync_time: Number(data.sync_time),
              saved_at: Date.now(),
              data: data
            };
            _context31.n = 13;
            return saveSetting(database, pendingDelta);
          case 13:
            _context31.n = 14;
            return safeLog(database, {
              type: 'periodic_inventory_delta_ready',
              count: (data.products.length || 0) + (data.members.length || 0) + (data.deleted_ids.length || 0),
              message: 'تغییرات موجودی به‌صورت امضاشده دریافت شد و برای اعمال امن در پایگاه دادهٔ اپ ذخیره شد.'
            });
          case 14:
            _context31.n = 15;
            return notifyClients({
              type: 'WSM_SW_PERIODIC_DELTA_READY',
              sync_time: Number(data.sync_time),
              products: data.products.length,
              members: data.members.length,
              deleted: data.deleted_ids.length
            });
          case 15:
            return _context31.a(2, {
              sync_time: Number(data.sync_time),
              products: data.products.length,
              members: data.members.length
            });
          case 16:
            _context31.p = 16;
            database.close();
            return _context31.f(16);
          case 17:
            return _context31.a(2);
        }
      }, _callee29, null, [[2,, 16, 17]]);
    }));
    return function runPeriodicInventorySync() {
      return _ref29.apply(this, arguments);
    };
  }();
  var isWordPressApiRequest = function isWordPressApiRequest(url) {
    return /\/wp-json(?:\/|$)/i.test(url.pathname) || url.searchParams.has('rest_route') || /\/wp-admin\/admin-ajax\.php$/i.test(url.pathname);
  };
  var isAppUIRequest = function isAppUIRequest(request, url, scope) {
    if (url.origin !== scope.origin || url.pathname.indexOf(scope.pathname) !== 0) return false;
    if (request.mode === 'navigate') return true;
    var destination = String(request.destination || '').toLowerCase();
    if (['document', 'script', 'style', 'image', 'font', 'manifest', 'worker'].indexOf(destination) !== -1) return true;
    if (destination === 'manifest' || /\/manifest\.json$/i.test(url.pathname)) return true;
    // Arbitrary JSON can contain user/API data; only the static app manifest is cacheable.
    return /\.(?:html?|css|mjs|js|webmanifest|png|jpe?g|webp|gif|svg|ico|woff2?|ttf|otf)$/i.test(url.pathname);
  };
  var isCacheQuotaError = function isCacheQuotaError(error) {
    return !!(error && (error.name === 'QuotaExceededError' || error.name === 'NS_ERROR_DOM_QUOTA_REACHED' || Number(error.code) === 22 || Number(error.code) === 1014 || /quota/i.test(String(error.message || ''))));
  };
  var notifyCacheQuotaWarning = /*#__PURE__*/function () {
    var _ref31 = _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee31(message) {
      var notice, _t28;
      return _regenerator().w(function (_context33) {
        while (1) switch (_context33.p = _context33.n) {
          case 0:
            notice = {
              type: 'WSM_SW_CACHE_QUOTA_WARNING',
              message: String(message || 'حافظهٔ آفلاین دستگاه پر شده است؛ همگام‌سازی را اجرا یا فضای دستگاه را آزاد کنید.')
            };
            _context33.p = 1;
            _context33.n = 2;
            return notifyClients(notice);
          case 2:
            _context33.n = 4;
            break;
          case 3:
            _context33.p = 3;
            _t28 = _context33.v;
          case 4:
            return _context33.a(2);
        }
      }, _callee31, null, [[1, 3]]);
    }));
    return function notifyCacheQuotaWarning(_x28) {
      return _ref31.apply(this, arguments);
    };
  }();
  var offlineNavigationFallback = /*#__PURE__*/function () {
    var _ref32 = _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee32(cache) {
      var scope, _t29, _t30;
      return _regenerator().w(function (_context34) {
        while (1) switch (_context34.n) {
          case 0:
            scope = self.registration && self.registration.scope ? self.registration.scope : self.location.href;
            _context34.n = 1;
            return cache.match(new URL('./desktop.html', scope).href);
          case 1:
            _t30 = _context34.v;
            if (_t30) {
              _context34.n = 3;
              break;
            }
            _context34.n = 2;
            return cache.match(new URL('./index.html', scope).href);
          case 2:
            _t30 = _context34.v;
          case 3:
            _t29 = _t30;
            if (_t29) {
              _context34.n = 4;
              break;
            }
            _t29 = Response.error();
          case 4:
            return _context34.a(2, _t29);
        }
      }, _callee32);
    }));
    return function offlineNavigationFallback(_x29) {
      return _ref32.apply(this, arguments);
    };
  }();
  var cacheFirstUIResponse = /*#__PURE__*/function () {
    var _ref33 = _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee34(request, event) {
      var cache, cached, isNavigation, scope, requestUrl, scopePath, requestPath, refreshPromise, fallback, response, _t32, _t33, _t34;
      return _regenerator().w(function (_context36) {
        while (1) switch (_context36.p = _context36.n) {
          case 0:
            _context36.n = 1;
            return caches.open(CACHE_NAME);
          case 1:
            cache = _context36.v;
            _context36.n = 2;
            return cache.match(request, {
              ignoreSearch: true
            });
          case 2:
            cached = _context36.v;
            isNavigation = request.mode === 'navigate' || String(request.destination || '').toLowerCase() === 'document';
            if (!isNavigation) {
              _context36.n = 10;
              break;
            }
            if (cached) {
              _context36.n = 4;
              break;
            }
            scope = new URL(self.registration && self.registration.scope ? self.registration.scope : self.location.href);
            requestUrl = new URL(request.url);
            scopePath = scope.pathname.replace(/\/+$/, '');
            requestPath = requestUrl.pathname.replace(/\/+$/, '');
            if (!(requestUrl.origin === scope.origin && requestPath === scopePath)) {
              _context36.n = 4;
              break;
            }
            _context36.n = 3;
            return cache.match(new URL('./index.html', scope).href);
          case 3:
            cached = _context36.v;
          case 4:
            // Stale-while-revalidate: render the cached app immediately, then refresh
            // its HTML in the background. This avoids waiting on a slow network for
            // every app redirect while still fetching an updated document each visit.
            refreshPromise = fetch(request, {
              cache: 'no-store'
            }).then(/*#__PURE__*/function () {
              var _ref34 = _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee33(freshDocument) {
                var _t31;
                return _regenerator().w(function (_context35) {
                  while (1) switch (_context35.p = _context35.n) {
                    case 0:
                      if (!(freshDocument && freshDocument.ok && freshDocument.type !== 'opaque')) {
                        _context35.n = 6;
                        break;
                      }
                      _context35.p = 1;
                      _context35.n = 2;
                      return cache.put(request, freshDocument.clone());
                    case 2:
                      _context35.n = 6;
                      break;
                    case 3:
                      _context35.p = 3;
                      _t31 = _context35.v;
                      if (!isCacheQuotaError(_t31)) {
                        _context35.n = 5;
                        break;
                      }
                      _context35.n = 4;
                      return notifyCacheQuotaWarning();
                    case 4:
                      _context35.n = 6;
                      break;
                    case 5:
                      if (self.console && self.console.warn) self.console.warn('[WSM SW] Refreshed app document was not cached.', _t31);
                    case 6:
                      return _context35.a(2, freshDocument);
                  }
                }, _callee33, null, [[1, 3]]);
              }));
              return function (_x32) {
                return _ref34.apply(this, arguments);
              };
            }());
            if (event && typeof event.waitUntil === 'function') {
              try {
                event.waitUntil(refreshPromise.then(function () {}, function () {
                  if (self.console && self.console.warn) self.console.warn('[WSM SW] Background document refresh failed.');
                }));
              } catch (waitUntilError) {}
            }
            if (!cached) {
              _context36.n = 5;
              break;
            }
            return _context36.a(2, cached);
          case 5:
            _context36.p = 5;
            _context36.n = 6;
            return refreshPromise;
          case 6:
            return _context36.a(2, _context36.v);
          case 7:
            _context36.p = 7;
            _t32 = _context36.v;
            _context36.n = 8;
            return offlineNavigationFallback(cache);
          case 8:
            fallback = _context36.v;
            if (!(fallback && fallback.type !== 'error')) {
              _context36.n = 9;
              break;
            }
            return _context36.a(2, fallback);
          case 9:
            throw _t32;
          case 10:
            if (!cached) {
              _context36.n = 11;
              break;
            }
            return _context36.a(2, cached);
          case 11:
            _context36.p = 11;
            _context36.n = 12;
            return fetch(request);
          case 12:
            response = _context36.v;
            if (!(response && response.ok && response.type !== 'opaque')) {
              _context36.n = 18;
              break;
            }
            _context36.p = 13;
            _context36.n = 14;
            return cache.put(request, response.clone());
          case 14:
            _context36.n = 18;
            break;
          case 15:
            _context36.p = 15;
            _t33 = _context36.v;
            if (!isCacheQuotaError(_t33)) {
              _context36.n = 17;
              break;
            }
            _context36.n = 16;
            return notifyCacheQuotaWarning();
          case 16:
            _context36.n = 18;
            break;
          case 17:
            if (self.console && self.console.warn) self.console.warn('[WSM SW] Static UI response was not cached.', _t33);
          case 18:
            return _context36.a(2, response);
          case 19:
            _context36.p = 19;
            _t34 = _context36.v;
            if (!(request.mode === 'navigate')) {
              _context36.n = 21;
              break;
            }
            _context36.n = 20;
            return offlineNavigationFallback(cache);
          case 20:
            fallback = _context36.v;
            if (!(fallback && fallback.type !== 'error')) {
              _context36.n = 21;
              break;
            }
            return _context36.a(2, fallback);
          case 21:
            throw _t34;
          case 22:
            return _context36.a(2);
        }
      }, _callee34, null, [[13, 15], [11, 19], [5, 7]]);
    }));
    return function cacheFirstUIResponse(_x30, _x31) {
      return _ref33.apply(this, arguments);
    };
  }();
  var hasSensitiveImageCredentials = function hasSensitiveImageCredentials(request, url) {
    if (url.protocol !== 'https:' || request.credentials === 'include') return true;
    if (request.headers && (request.headers.has('authorization') || request.headers.has('cookie') || request.headers.has('x-wsm-token'))) return true;
    var sensitive = /(?:^|[-_])(?:access.?token|refresh.?token|token|auth(?:orization)?|api.?key|key(?:.?id)?|signature|sig|nonce|ticket|credential|session|jwt|awsaccesskeyid)(?:$|[-_])/i;
    var params = new URLSearchParams(url.search || '');
    var found = false;
    params.forEach(function (value, name) {
      if (sensitive.test(name)) found = true;
    });
    return found;
  };
  var isCacheableImageResponse = function isCacheableImageResponse(response) {
    if (!response) return false;
    if (response.type === 'opaque') return true;
    return response.ok && /^image\//i.test(String(response.headers && response.headers.get('content-type') || ''));
  };
  var trimOldestImageCacheEntries = /*#__PURE__*/function () {
    var _ref35 = _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee35(cache, keepRequest, maximumToRemove) {
      var keys, removed, keepUrl, index;
      return _regenerator().w(function (_context37) {
        while (1) switch (_context37.n) {
          case 0:
            _context37.n = 1;
            return cache.keys();
          case 1:
            keys = _context37.v;
            removed = 0;
            keepUrl = keepRequest && keepRequest.url ? keepRequest.url : '';
            index = 0;
          case 2:
            if (!(index < keys.length && removed < maximumToRemove)) {
              _context37.n = 6;
              break;
            }
            if (!(keepUrl && keys[index].url === keepUrl)) {
              _context37.n = 3;
              break;
            }
            return _context37.a(3, 5);
          case 3:
            _context37.n = 4;
            return cache.delete(keys[index]);
          case 4:
            if (!_context37.v) {
              _context37.n = 5;
              break;
            }
            removed++;
          case 5:
            index++;
            _context37.n = 2;
            break;
          case 6:
            return _context37.a(2, removed);
        }
      }, _callee35);
    }));
    return function trimOldestImageCacheEntries(_x33, _x34, _x35) {
      return _ref35.apply(this, arguments);
    };
  }();
  var putCrossOriginImage = /*#__PURE__*/function () {
    var _ref36 = _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee36(cache, request, response) {
      var keys, _t35, _t36, _t37;
      return _regenerator().w(function (_context38) {
        while (1) switch (_context38.p = _context38.n) {
          case 0:
            _context38.p = 0;
            _context38.n = 1;
            return cache.put(request, response.clone());
          case 1:
            _context38.n = 10;
            break;
          case 2:
            _context38.p = 2;
            _t35 = _context38.v;
            if (!isCacheQuotaError(_t35)) {
              _context38.n = 9;
              break;
            }
            _context38.p = 3;
            _context38.n = 4;
            return trimOldestImageCacheEntries(cache, request, 12);
          case 4:
            _context38.n = 5;
            return cache.put(request, response.clone());
          case 5:
            _context38.n = 8;
            break;
          case 6:
            _context38.p = 6;
            _t36 = _context38.v;
            _context38.n = 7;
            return notifyCacheQuotaWarning();
          case 7:
            return _context38.a(2, false);
          case 8:
            _context38.n = 10;
            break;
          case 9:
            if (self.console && self.console.warn) self.console.warn('[WSM SW] Cross-origin image was not cached.', _t35);
            return _context38.a(2, false);
          case 10:
            _context38.p = 10;
            _context38.n = 11;
            return cache.keys();
          case 11:
            keys = _context38.v;
            if (!(keys.length > MAX_CROSS_ORIGIN_IMAGE_ENTRIES)) {
              _context38.n = 12;
              break;
            }
            _context38.n = 12;
            return trimOldestImageCacheEntries(cache, request, keys.length - MAX_CROSS_ORIGIN_IMAGE_ENTRIES);
          case 12:
            _context38.n = 14;
            break;
          case 13:
            _context38.p = 13;
            _t37 = _context38.v;
          case 14:
            return _context38.a(2, true);
        }
      }, _callee36, null, [[10, 13], [3, 6], [0, 2]]);
    }));
    return function putCrossOriginImage(_x36, _x37, _x38) {
      return _ref36.apply(this, arguments);
    };
  }();
  var cacheFirstCrossOriginImage = /*#__PURE__*/function () {
    var _ref37 = _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee37(request) {
      var cache, cached, response, _t38, _t39;
      return _regenerator().w(function (_context39) {
        while (1) switch (_context39.p = _context39.n) {
          case 0:
            cache = null, cached = null;
            _context39.p = 1;
            _context39.n = 2;
            return caches.open(IMAGE_CACHE_NAME);
          case 2:
            cache = _context39.v;
            _context39.n = 3;
            return cache.match(request);
          case 3:
            cached = _context39.v;
            _context39.n = 5;
            break;
          case 4:
            _context39.p = 4;
            _t38 = _context39.v;
            cache = null;
          case 5:
            if (!cached) {
              _context39.n = 6;
              break;
            }
            return _context39.a(2, cached);
          case 6:
            _context39.p = 6;
            _context39.n = 7;
            return fetch(request);
          case 7:
            response = _context39.v;
            if (!(cache && isCacheableImageResponse(response))) {
              _context39.n = 8;
              break;
            }
            _context39.n = 8;
            return putCrossOriginImage(cache, request, response);
          case 8:
            return _context39.a(2, response);
          case 9:
            _context39.p = 9;
            _t39 = _context39.v;
            if (!cached) {
              _context39.n = 10;
              break;
            }
            return _context39.a(2, cached);
          case 10:
            throw _t39;
          case 11:
            return _context39.a(2);
        }
      }, _callee37, null, [[6, 9], [1, 4]]);
    }));
    return function cacheFirstCrossOriginImage(_x39) {
      return _ref37.apply(this, arguments);
    };
  }();
  /* WP Store Manager — Offline-First PWA shell and signed Background Sync.
   * Production Vite builds sync the complete emitted app shell and a content-based
   * cache version into this worker for a reliable offline cold-start.
   * Signed REST requests remain network-only in this worker; selected GETs use the
   * page-level, token-scoped Dexie cache and never include delta-sync or mutations.
   */
  var VERSION = 'wsm-offline-shell-5f3752e6d668';
  var CACHE_NAME = 'wsm-offline-shell-5f3752e6d668';
  var IMAGE_CACHE_NAME = 'wsm-offline-images-v1';
  var MAX_CROSS_ORIGIN_IMAGE_ENTRIES = 250;
  // Vite rewrites this source fallback to include every emitted assets/ file in the built app shell.
  var APP_SHELL_PATHS = [
    "./diagnostics.js",
    "./index.html",
    "./connect.html",
    "./desktop.html",
    "./club.html",
    "./manifest.json",
    "./dexie-4.4.6.min.js",
    "./ui-unified.css",
    "./ui-unified-charts.js",
    "./settings-workspace.js",
    "./buffet-header.js",
    "./variable-products.js",
    "./attendance-live-search.js",
    "./locker-management.js",
    "./staff-payroll.js",
    "./order-cancel-controls.js",
    "./icon-192.png",
    "./icon-512.png",
    "./fonts/Vazirmatn-Variable.woff2",
    "./assets/Vazirmatn-Variable-BeciDpKm.woff2",
    "./assets/desktop-BtmGuwj9.css",
    "./assets/dexie-4.4.6.min-DbuowSWJ-DbuowSWJ-xjW4ZxMB-CFQGKaR9-BwouD7F1.js",
    "./assets/icon-192-D4N4yZyw.png",
    "./assets/index-CGULLPG5.js",
    "./assets/index-CyO1KCU8.css"
];
  var DB_NAME = 'WSM_Offline_DB';
  var SYNC_TAG = 'wsm-sync-queue';
  var LEGACY_SYNC_TAG = 'wsm-sync-outbox';
  var PERIODIC_STOCK_SYNC_TAG = 'wsm-periodic-stock-refresh';
  var LAST_SYNC_WATERMARK_KEY = 'sync_last_watermark';
  var PENDING_DELTA_KEY = 'sync_pending_delta';
  var LOG_SETTING_KEY = 'sync_logs_pending';
  var AUTH_SETTING_KEY = 'sync_auth';
  var PROCESSING_STALE_MS = 5 * 60 * 1000;
  var MAX_SERVER_RETRIES = 3;
  var MAX_BACKGROUND_ITEMS = 50;
  var BACKGROUND_SYNC_TIME_BUDGET_MS = 90000;
  var REQUEST_TIMEOUT_MS = 30000;
  var AUTH_REFRESH_TIMEOUT_MS = 15000;
  self.addEventListener('install', function (event) {
    event.waitUntil(precacheAppShell().then(function () {
      return self.clients.matchAll({
        type: 'window',
        includeUncontrolled: true
      });
    }).then(function (clients) {
      clients.forEach(function (client) {
        client.postMessage({
          type: 'WSM_SW_UPDATE_READY',
          version: VERSION
        });
      });
    }));
  });
  self.addEventListener('message', function (event) {
    var data = event && event.data ? event.data : {};
    if (data.type === 'WSM_SKIP_WAITING') {
      event.waitUntil(self.skipWaiting());
      return;
    }
    if (data.type === 'WSM_RUN_ORDER_STATUS_SYNC') {
      var sourceUrl = event && event.source && event.source.url;
      try {
        if (!sourceUrl || new URL(sourceUrl).origin !== self.location.origin) return;
      } catch (error) {
        return;
      }
      var queueIds = Array.isArray(data.queue_ids) ? data.queue_ids.slice(0, MAX_BACKGROUND_ITEMS) : [];
      event.waitUntil(runOrderStatusSyncFromPage(queueIds));
    }
  });
  // Explicit retirement of the pre-content-hash raffle shell; never reuse it as the current cache.
  var LEGACY_RAFFLE_CACHE = 'wsm-offline-shell-v84-2.3.0.98-raffle-coupon-expiry-r1';
  self.addEventListener('activate', function (event) {
    event.waitUntil(caches.keys().then(function (keys) {
      return Promise.all(keys.map(function (key) {
        if ((key === LEGACY_RAFFLE_CACHE || key.indexOf('wsm-') === 0) && key !== CACHE_NAME && key !== IMAGE_CACHE_NAME) {
          return caches.delete(key);
        }
      }));
    }).then(function () {
      return self.clients.claim();
    }).then(function () {
      return self.clients.matchAll({
        type: 'window',
        includeUncontrolled: true
      });
    }).then(function (clients) {
      clients.forEach(function (client) {
        client.postMessage({
          type: 'WSM_SW_ACTIVE',
          version: VERSION
        });
      });
    }));
  });
  self.addEventListener('sync', function (event) {
    if (!event || event.tag !== SYNC_TAG && event.tag !== LEGACY_SYNC_TAG) return;
    event.waitUntil(runBackgroundOutboxSync().catch(/*#__PURE__*/function () {
      var _ref27 = _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee27(error) {
        var database, _t21;
        return _regenerator().w(function (_context29) {
          while (1) switch (_context29.p = _context29.n) {
            case 0:
              _context29.p = 0;
              _context29.n = 1;
              return openLocalDatabase();
            case 1:
              database = _context29.v;
              _context29.n = 2;
              return safeLog(database, {
                type: 'background_sync_error',
                message: String(error && error.message || 'Background Sync failed.').slice(0, 500)
              });
            case 2:
              _context29.n = 3;
              return notifyClients({
                type: 'WSM_SW_SYNC_COMPLETE',
                error: true
              });
            case 3:
              database.close();
              _context29.n = 5;
              break;
            case 4:
              _context29.p = 4;
              _t21 = _context29.v;
            case 5:
              throw error;
            case 6:
              return _context29.a(2);
          }
        }, _callee27, null, [[0, 4]]);
      }));
      return function (_x23) {
        return _ref27.apply(this, arguments);
      };
    }()));
  });
  self.addEventListener('periodicsync', function (event) {
    if (!event || event.tag !== PERIODIC_STOCK_SYNC_TAG) return;
    event.waitUntil(runPeriodicInventorySync().catch(/*#__PURE__*/function () {
      var _ref30 = _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee30(error) {
        var database, _t27;
        return _regenerator().w(function (_context32) {
          while (1) switch (_context32.p = _context32.n) {
            case 0:
              _context32.p = 0;
              _context32.n = 1;
              return openLocalDatabase();
            case 1:
              database = _context32.v;
              _context32.n = 2;
              return safeLog(database, {
                type: 'periodic_inventory_error',
                message: String(error && error.message || 'Periodic inventory sync failed.').slice(0, 500)
              });
            case 2:
              database.close();
              _context32.n = 4;
              break;
            case 3:
              _context32.p = 3;
              _t27 = _context32.v;
            case 4:
              throw error;
            case 5:
              return _context32.a(2);
          }
        }, _callee30, null, [[0, 3]]);
      }));
      return function (_x27) {
        return _ref30.apply(this, arguments);
      };
    }()));
  });
  self.addEventListener('fetch', function (event) {
    var request = event.request;
    if (!request || request.method !== 'GET') return;
    var url = new URL(request.url);
    if (url.origin !== self.location.origin) {
      // Cache only public HTTPS image requests; never cache arbitrary third-party
      // data, authenticated requests, or URLs carrying token/signature parameters.
      if (String(request.destination || '').toLowerCase() === 'image' && !isWordPressApiRequest(url) && !hasSensitiveImageCredentials(request, url)) {
        event.respondWith(cacheFirstCrossOriginImage(request));
      }
      return;
    }

    // WordPress REST/API is strictly network-only. No cached API response is
    // consulted, even when an older worker or cache contains one.
    if (isWordPressApiRequest(url)) {
      event.respondWith(fetch(request, {
        cache: 'no-store'
      }));
      return;
    }
    var scope = new URL(self.registration && self.registration.scope ? self.registration.scope : self.location.href);
    if (!isAppUIRequest(request, url, scope)) return;
    event.respondWith(cacheFirstUIResponse(request, event));
  });
}
