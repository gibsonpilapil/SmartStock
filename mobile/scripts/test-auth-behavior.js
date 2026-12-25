// mobile/scripts/test-auth-behavior.js
// Runnable behavior check for AuthService forced password recovery & navigation flow
// Uses Node.js assert and TypeScript transpiler (zero external test frameworks/packages)
// Pure in-memory fake fetch and storage; strictly zero network calls.

const fs = require('fs');
const path = require('path');
const assert = require('assert');
const vm = require('vm');
const ts = require('typescript');

const MOBILE_DIR = path.resolve(__dirname, '..');
const AUTH_TS_PATH = path.join(MOBILE_DIR, 'src', 'services', 'auth.ts');
const CONFIG_TS_PATH = path.join(MOBILE_DIR, 'src', 'config', 'api.ts');
const PERM_TS_PATH = path.join(MOBILE_DIR, 'src', 'permissions.ts');
const APP_TS_PATH = path.join(MOBILE_DIR, 'App.tsx');

function transpileTs(filePath) {
  const code = fs.readFileSync(filePath, 'utf8');
  const result = ts.transpileModule(code, {
    compilerOptions: {
      module: ts.ModuleKind.CommonJS,
      target: ts.ScriptTarget.ES2022,
      esModuleInterop: true,
      jsx: ts.JsxEmit.React,
    },
  });
  return result.outputText;
}

// In-memory AsyncStorage implementation
function createFakeStorage() {
  const store = new Map();
  return {
    _store: store,
    getItem: async (key) => (store.has(key) ? store.get(key) : null),
    setItem: async (key, val) => { store.set(key, String(val)); },
    removeItem: async (key) => { store.delete(key); },
    multiRemove: async (keys) => { for (const k of keys) store.delete(k); },
    getAllKeys: async () => Array.from(store.keys()),
    clear: () => store.clear(),
  };
}

// Load transpiled modules in VM sandbox with isolated state
function createAuthEnvironment() {
  const fakeStorage = createFakeStorage();
  let pushRegistrationCount = 0;
  let fetchHandlers = [];

  const fakePushService = {
    register: async () => {
      pushRegistrationCount++;
      return 'fake-push-token';
    },
  };

  const fakeStorageService = {
    clearCurrentUserData: async () => {},
  };

  // Safe fake fetch - strictly asserts no live calls reach any real host
  const fakeFetch = async (url, options = {}) => {
    if (fetchHandlers.length === 0) {
      throw new Error(`Unexpected fetch call to ${url} with options: ${JSON.stringify(options)}`);
    }
    const handler = fetchHandlers.shift();
    return handler(url, options);
  };

  // Mock response builder
  const mockResponse = (status, body, ok = status >= 200 && status < 300) => ({
    status,
    ok,
    clone() {
      return this;
    },
    json: async () => body,
    text: async () => JSON.stringify(body),
  });

  const sandbox = {
    console: {
      log: () => {},
      warn: () => {},
      error: () => {},
      info: () => {},
    },
    setTimeout,
    clearTimeout,
    AbortController: global.AbortController,
    fetch: fakeFetch,
    process,
    Buffer,
  };

  const context = vm.createContext(sandbox);

  // Transpile config
  const configJs = transpileTs(CONFIG_TS_PATH);
  const configModule = { exports: {} };
  const runConfig = new vm.Script(`
    (function(module, exports) {
      ${configJs}
    })(configModule, configModule.exports);
  `);
  context.configModule = configModule;
  runConfig.runInContext(context);
  const configExports = configModule.exports;

  // Transpile permissions
  const permJs = transpileTs(PERM_TS_PATH);
  const permModule = { exports: {} };
  const runPerm = new vm.Script(`
    (function(module, exports) {
      ${permJs}
    })(permModule, permModule.exports);
  `);
  context.permModule = permModule;
  runPerm.runInContext(context);
  const permExports = permModule.exports;

  let activeRunner = null;
  const fakeReact = {
    useState(initial) {
      if (!activeRunner) throw new Error('useState called outside runner');
      return activeRunner.useState(initial);
    },
    useEffect(cb, deps) {
      if (!activeRunner) throw new Error('useEffect called outside runner');
      activeRunner.useEffect(cb, deps);
    },
    useRef(initial) {
      if (!activeRunner) throw new Error('useRef called outside runner');
      return activeRunner.useRef(initial);
    },
    useCallback(fn) { return fn; },
    useMemo(fn) { return fn(); },
    createElement(type, props, ...children) {
      const p = { ...(props || {}) };
      if (children.length === 1) p.children = children[0];
      else if (children.length > 1) p.children = children;
      return {
        type: typeof type === 'function' ? (type.name || 'Component') : type,
        props: p,
      };
    },
    Fragment: 'React.Fragment',
  };

  class HookRunner {
    constructor(Component) {
      this.Component = Component;
      this.hookIndex = 0;
      this.states = [];
      this.effects = [];
      this.dirty = false;
      this.tree = null;
      this.resetLog = [];
      this.render();
    }
    useState(initial) {
      const idx = this.hookIndex++;
      if (this.states.length <= idx) {
        this.states[idx] = typeof initial === 'function' ? initial() : initial;
      }
      const setState = (next) => {
        const val = typeof next === 'function' ? next(this.states[idx]) : next;
        if (this.states[idx] !== val) {
          this.states[idx] = val;
          this.dirty = true;
        }
      };
      return [this.states[idx], setState];
    }
    useEffect(cb, deps) {
      const idx = this.hookIndex++;
      const prev = this.effects[idx];
      let changed = true;
      if (prev && prev.deps && deps) {
        changed = deps.some((d, i) => !Object.is(d, prev.deps[i]));
      }
      this.effects[idx] = { cb, deps, changed, cleanup: prev ? prev.cleanup : undefined };
    }
    useRef(initial) {
      const idx = this.hookIndex++;
      if (this.states.length <= idx) {
        this.states[idx] = { current: initial };
      }
      return this.states[idx];
    }
    render() {
      activeRunner = this;
      this.hookIndex = 0;
      this.tree = this.Component({});
      for (const eff of this.effects) {
        if (eff && eff.changed) {
          if (typeof eff.cleanup === 'function') eff.cleanup();
          eff.cleanup = eff.cb();
          eff.changed = false;
        }
      }
      activeRunner = null;
    }
    flush() {
      let loops = 0;
      while (this.dirty && loops < 50) {
        loops++;
        this.dirty = false;
        this.render();
      }
      return this.tree;
    }
    async flushAsync(waitMs = 25) {
      await new Promise((r) => setTimeout(r, waitMs));
      return this.flush();
    }
    getRegisteredScreens() {
      this.flush();
      const screens = [];
      function walk(node) {
        if (!node) return;
        if (Array.isArray(node)) {
          node.forEach(walk);
          return;
        }
        if (typeof node !== 'object') return;
        if (node.type === 'Stack.Screen' || (node.props && node.props.name && !node.type?.includes?.('Navigator'))) {
          if (node.props && node.props.name) {
            screens.push(node.props.name);
          }
        }
        if (node.props && node.props.children) {
          walk(node.props.children);
        }
      }
      walk(this.tree);
      return screens;
    }
    getInitialRouteName() {
      this.flush();
      let route = null;
      function walk(node) {
        if (!node) return;
        if ((node.type === 'Stack.Navigator' || node.type === 'Navigator' || (typeof node.type === 'string' && node.type.includes('Navigator'))) && node.props && node.props.initialRouteName) {
          route = node.props.initialRouteName;
          return;
        }
        if (node.props && node.props.children) {
          if (Array.isArray(node.props.children)) {
            for (const c of node.props.children) walk(c);
          } else {
            walk(node.props.children);
          }
        }
      }
      walk(this.tree);
      return route;
    }
    unmount() {
      for (const eff of this.effects) {
        if (eff && typeof eff.cleanup === 'function') eff.cleanup();
      }
    }
  }

  const envResetLog = [];
  const customRequire = (id) => {
    if (id === 'react') {
      return { default: fakeReact, ...fakeReact };
    }
    if (id === '@react-native-async-storage/async-storage') {
      return { default: fakeStorage, ...fakeStorage };
    }
    if (id === './storage' || id === '../services/storage') {
      return { StorageService: fakeStorageService };
    }
    if (id === './push' || id === '../services/push') {
      return { PushService: fakePushService };
    }
    if (id === '../config/api') {
      return configExports;
    }
    if (id === '../permissions' || id === './permissions' || id === './src/permissions') {
      return permExports;
    }
    if (id === './src/services/auth' || id === './auth') {
      return authModule.exports;
    }
    if (id === '@react-navigation/native') {
      return {
        DefaultTheme: {},
        DarkTheme: {},
        NavigationContainer: (props) => ({ type: 'NavigationContainer', props }),
        createNavigationContainerRef: () => ({
          isReady: () => true,
          reset: (action) => {
            envResetLog.push(action);
            if (activeRunner) activeRunner.resetLog.push(action);
          },
          getCurrentRoute: () => ({ name: 'Login' }),
          navigate: () => {},
        }),
      };
    }
    if (id === '@react-navigation/native-stack') {
      return {
        createNativeStackNavigator: () => ({
          Navigator: (props) => ({ type: 'Stack.Navigator', props }),
          Screen: (props) => ({ type: 'Stack.Screen', props }),
          Group: (props) => ({ type: 'Stack.Group', props }),
        }),
      };
    }
    if (id === 'react-native') {
      return {
        ActivityIndicator: (props) => ({ type: 'ActivityIndicator', props }),
        View: (props) => ({ type: 'View', props }),
      };
    }
    if (id === 'expo-status-bar') {
      return {
        StatusBar: (props) => ({ type: 'StatusBar', props }),
      };
    }
    if (id === './src/theme/ThemeContext' || id === '../theme/ThemeContext') {
      return {
        ThemeProvider: (props) => props.children,
        useTheme: () => ({
          colors: { background: '#121212', surface: '#1e1e1e', textPrimary: '#ffffff', border: '#2c2c2c', primary: '#2563eb' },
          mode: 'dark',
        }),
      };
    }
    if (id === './src/components/ui/Toast' || id === '../components/ui/Toast') {
      return {
        ToastProvider: (props) => props.children,
        useToast: () => ({ show: () => {} }),
      };
    }
    if (id === 'react-native-safe-area-context') {
      return {
        SafeAreaProvider: (props) => props.children,
        useSafeAreaInsets: () => ({ top: 0, bottom: 0, left: 0, right: 0 }),
      };
    }
    if (id.includes('Screen')) {
      return () => null;
    }
    throw new Error(`Unexpected require in test environment: ${id}`);
  };

  const authJs = transpileTs(AUTH_TS_PATH);
  const authModule = { exports: {} };
  context.customRequire = customRequire;
  context.authModule = authModule;

  const runAuth = new vm.Script(`
    (function(module, exports, require) {
      ${authJs}
    })(authModule, authModule.exports, customRequire);
  `);
  runAuth.runInContext(context);

  const AuthService = authModule.exports.AuthService;

  const mountApp = () => {
    const rawAppCode = fs.readFileSync(APP_TS_PATH, 'utf8');
    const appCodeWithExport = rawAppCode.includes('export const AppContent')
      ? rawAppCode
      : rawAppCode.replace('const AppContent: React.FC', 'export const AppContent: React.FC');
    const appJs = ts.transpileModule(appCodeWithExport, {
      compilerOptions: {
        module: ts.ModuleKind.CommonJS,
        target: ts.ScriptTarget.ES2022,
        esModuleInterop: true,
        jsx: ts.JsxEmit.React,
      },
    }).outputText;
    const appModule = { exports: {} };
    context.appModule = appModule;
    new vm.Script(`
      (function(module, exports, require) {
        ${appJs}
      })(appModule, appModule.exports, customRequire);
    `).runInContext(context);
    const AppContent = appModule.exports.AppContent;
    if (!AppContent) {
      throw new Error('Could not resolve AppContent from App.tsx');
    }
    return new HookRunner(AppContent);
  };

  return {
    AuthService,
    fakeStorage,
    getPushRegistrationCount: () => pushRegistrationCount,
    setNextFetchResponse: (fn) => fetchHandlers.push(fn),
    mockResponse,
    HOME_ROUTE: permExports.HOME_ROUTE,
    mountApp,
    resetLog: envResetLog,
  };
}

async function runTests() {
  console.log('--- Starting AuthService & Forced Password Recovery Tests ---');
  let passed = 0;
  let failed = 0;

  // Test 1: Normal login stores token/user, invokes push, and resolves to HOME_ROUTE
  try {
    const env = createAuthEnvironment();
    const normalUser = {
      id: 10,
      name: 'Cashier Alice',
      email: 'alice@store.com',
      role: 'Cashier',
      must_change_password: false,
    };

    env.setNextFetchResponse((url, options) => {
      assert(url.includes('/login'), `Expected login URL, got ${url}`);
      return env.mockResponse(200, {
        success: true,
        message: 'Login successful',
        data: {
          user: normalUser,
          token: 'token-abc-123',
          token_type: 'Bearer',
        },
      });
    });

    const res = await env.AuthService.login({ email: 'alice@store.com', password: 'secretpassword' });
    assert.strictEqual(res.user.id, 10);
    assert.strictEqual(res.token, 'token-abc-123');

    const storedUser = await env.AuthService.getCurrentUser();
    assert.strictEqual(storedUser.email, 'alice@store.com');
    assert.strictEqual(storedUser.must_change_password, false);

    // Push registration should have fired
    assert.strictEqual(env.getPushRegistrationCount(), 1, 'Push registration should be invoked for normal user');

    // Route choice
    const route = env.AuthService.resolveAuthRoute ? env.AuthService.resolveAuthRoute(true, storedUser) : 'MISSING_METHOD';
    assert.strictEqual(route, 'Dashboard', 'Normal cashier lands on Dashboard');

    console.log('PASS: 1. Normal login handles storage, push registration, and navigation route');
    passed++;
  } catch (err) {
    console.error('FAIL: 1. Normal login:', err.message);
    failed++;
  }

  // Test 2: Forced user login stores must_change_password: true, blocks push registration, resolves ChangePassword
  try {
    const env = createAuthEnvironment();
    const forcedUser = {
      id: 12,
      name: 'Manager Bob',
      email: 'bob@store.com',
      role: 'Manager',
      must_change_password: true,
    };

    env.setNextFetchResponse((url, options) => {
      assert(url.includes('/login'), `Expected login URL, got ${url}`);
      return env.mockResponse(200, {
        success: true,
        message: 'Login successful',
        data: {
          user: forcedUser,
          token: 'token-forced-xyz',
          token_type: 'Bearer',
        },
      });
    });

    const res = await env.AuthService.login({ email: 'bob@store.com', password: 'password' });
    assert.strictEqual(res.user.must_change_password, true);

    const storedUser = await env.AuthService.getCurrentUser();
    assert.strictEqual(storedUser.must_change_password, true);

    // Push registration MUST NOT run while must_change_password is true
    assert.strictEqual(env.getPushRegistrationCount(), 0, 'Push registration MUST be bypassed when must_change_password is true');

    const isForced = env.AuthService.isForcedPasswordChange ? await env.AuthService.isForcedPasswordChange() : false;
    assert.strictEqual(isForced, true, 'isForcedPasswordChange() must report true');

    const route = env.AuthService.resolveAuthRoute ? env.AuthService.resolveAuthRoute(true, storedUser) : 'MISSING_METHOD';
    assert.strictEqual(route, 'ChangePassword', 'Forced user route must resolve to ChangePassword');

    console.log('PASS: 2. Forced login flags user, prevents push bypass, and routes to ChangePassword');
    passed++;
  } catch (err) {
    console.error('FAIL: 2. Forced login:', err.message);
    failed++;
  }

  // Test 3: Startup / restored session fetchCurrentUser refreshes state, server failures preserve forced flag
  try {
    const env = createAuthEnvironment();
    await env.fakeStorage.setItem('@auth_token', 'stored-token');
    await env.fakeStorage.setItem('@auth_is_logged_in', 'true');
    await env.fakeStorage.setItem('@auth_user', JSON.stringify({
      id: 12,
      name: 'Manager Bob',
      email: 'bob@store.com',
      role: 'Manager',
      must_change_password: true,
    }));

    // Server returns network failure on GET /me
    env.setNextFetchResponse(() => {
      throw new Error('Network timeout');
    });

    let startupUser = await env.AuthService.getCurrentUser();
    try {
      if (typeof env.AuthService.fetchCurrentUser !== 'function') {
        throw new Error('fetchCurrentUser is not implemented');
      }
      startupUser = await env.AuthService.fetchCurrentUser();
    } catch (e) {
      // Ignored on startup
    }

    // Server failure must NOT clear forced flag from storage
    const preservedUser = await env.AuthService.getCurrentUser();
    assert.strictEqual(preservedUser.must_change_password, true, 'Forced flag must remain true on network failure');

    const route = env.AuthService.resolveAuthRoute(true, preservedUser);
    assert.strictEqual(route, 'ChangePassword');

    console.log('PASS: 3. Startup session preserves forced flag when GET /me fails');
    passed++;
  } catch (err) {
    console.error('FAIL: 3. Startup session:', err.message);
    failed++;
  }

  // Test 4: API 403 PASSWORD_CHANGE_REQUIRED marks cached user forced and emits auth event
  try {
    const env = createAuthEnvironment();
    await env.fakeStorage.setItem('@auth_token', 'valid-token');
    await env.fakeStorage.setItem('@auth_is_logged_in', 'true');
    await env.fakeStorage.setItem('@auth_user', JSON.stringify({
      id: 15,
      name: 'Staff Charlie',
      email: 'charlie@store.com',
      role: 'Staff',
      must_change_password: false,
    }));

    let receivedEvent = null;
    if (typeof env.AuthService.subscribe !== 'function') {
      throw new Error('AuthService.subscribe is not implemented');
    }
    const unsub = env.AuthService.subscribe((event) => {
      receivedEvent = event;
    });

    // Business endpoint returns 403 PASSWORD_CHANGE_REQUIRED
    env.setNextFetchResponse((url) => {
      return env.mockResponse(403, {
        success: false,
        code: 'PASSWORD_CHANGE_REQUIRED',
        message: 'Password change required before accessing this resource.',
      }, false);
    });

    let threw = false;
    try {
      await env.AuthService.apiRequest('/products', 'GET');
    } catch (err) {
      threw = true;
      assert(err.message.includes('Password change required'));
    }
    assert.strictEqual(threw, true, 'apiRequest should throw on 403');

    // Storage must now be updated with must_change_password: true
    const updatedCached = await env.AuthService.getCurrentUser();
    assert.strictEqual(updatedCached.must_change_password, true, 'Cached user should be marked forced on 403');

    // Listener must have been notified
    assert(receivedEvent !== null, 'Auth event must be emitted');
    assert.strictEqual(receivedEvent.type, 'password_change_required');
    assert.strictEqual(receivedEvent.forced, true);

    unsub();
    console.log('PASS: 4. 403 PASSWORD_CHANGE_REQUIRED marks user forced and emits auth event');
    passed++;
  } catch (err) {
    console.error('FAIL: 4. 403 handling:', err.message);
    failed++;
  }

  // Test 5: API 401 Session Expired clears auth storage and emits session_expired/null
  try {
    const env = createAuthEnvironment();
    await env.fakeStorage.setItem('@auth_token', 'stale-token');
    await env.fakeStorage.setItem('@auth_is_logged_in', 'true');
    await env.fakeStorage.setItem('@auth_user', JSON.stringify({
      id: 15,
      name: 'Staff Charlie',
      email: 'charlie@store.com',
      role: 'Staff',
      must_change_password: false,
    }));

    let receivedEvent = null;
    if (typeof env.AuthService.subscribe !== 'function') {
      throw new Error('AuthService.subscribe is not implemented');
    }
    const unsub = env.AuthService.subscribe((event) => {
      receivedEvent = event;
    });

    env.setNextFetchResponse(() => {
      return env.mockResponse(401, {
        message: 'Unauthenticated.',
      }, false);
    });

    let threw = false;
    try {
      await env.AuthService.apiRequest('/products', 'GET');
    } catch (e) {
      threw = true;
    }
    assert.strictEqual(threw, true, 'apiRequest should throw on 401');

    // Storage must be cleared
    assert.strictEqual(await env.fakeStorage.getItem('@auth_token'), null);
    assert.strictEqual(await env.fakeStorage.getItem('@auth_user'), null);
    assert.strictEqual(await env.fakeStorage.getItem('@auth_is_logged_in'), null);

    // Event must be emitted
    assert(receivedEvent !== null, 'Auth event must be emitted on 401');
    assert.strictEqual(receivedEvent.user, null);
    assert(receivedEvent.type === 'session_expired' || receivedEvent.type === 'logout');

    const route = env.AuthService.resolveAuthRoute(false, null);
    assert.strictEqual(route, 'Login');

    unsub();
    console.log('PASS: 5. 401 Session Expired clears storage and emits unauthenticated event');
    passed++;
  } catch (err) {
    console.error('FAIL: 5. 401 handling:', err.message);
    failed++;
  }

  // Test 6: updatePassword surfaces first validation message on 422
  try {
    const env = createAuthEnvironment();
    await env.fakeStorage.setItem('@auth_token', 'valid-token');
    await env.fakeStorage.setItem('@auth_user', JSON.stringify({
      id: 20,
      name: 'User Dave',
      email: 'dave@store.com',
      role: 'Staff',
      must_change_password: true,
    }));

    if (typeof env.AuthService.updatePassword !== 'function') {
      throw new Error('AuthService.updatePassword is not implemented');
    }

    env.setNextFetchResponse((url, options) => {
      return env.mockResponse(422, {
        message: 'The given data was invalid.',
        errors: {
          password: ['The new password cannot be the temporary default password.'],
        },
      }, false);
    });

    let caughtError = null;
    try {
      await env.AuthService.updatePassword({
        current_password: 'password',
        password: 'password',
        password_confirmation: 'password',
      });
    } catch (e) {
      caughtError = e;
    }

    assert(caughtError !== null, 'Should throw validation error');
    assert.strictEqual(
      caughtError.message,
      'The new password cannot be the temporary default password.',
      'Must surface first validation error message'
    );

    // Stored user must remain forced
    const user = await env.AuthService.getCurrentUser();
    assert.strictEqual(user.must_change_password, true, 'User must remain forced on validation failure');

    console.log('PASS: 6. updatePassword surfaces first validation message and keeps forced flag');
    passed++;
  } catch (err) {
    console.error('FAIL: 6. updatePassword validation error:', err.message);
    failed++;
  }

  // Test 7: updatePassword with data payload clears forced flag, keeps token, invokes push
  try {
    const env = createAuthEnvironment();
    await env.fakeStorage.setItem('@auth_token', 'active-token-999');
    await env.fakeStorage.setItem('@auth_is_logged_in', 'true');
    await env.fakeStorage.setItem('@auth_user', JSON.stringify({
      id: 25,
      name: 'Manager Eve',
      email: 'eve@store.com',
      role: 'Manager',
      must_change_password: true,
    }));

    let changeEvent = null;
    env.AuthService.subscribe((e) => { changeEvent = e; });

    const freshUser = {
      id: 25,
      name: 'Manager Eve',
      email: 'eve@store.com',
      role: 'Manager',
      must_change_password: false,
    };

    env.setNextFetchResponse((url, options) => {
      assert(url.includes('/user/password'), `Expected /user/password, got ${url}`);
      assert.strictEqual(options.method, 'PUT');
      const body = JSON.parse(options.body);
      assert.strictEqual(body.current_password, 'password');
      assert.strictEqual(body.password, 'NewSecurePass123!');
      assert.strictEqual(body.password_confirmation, 'NewSecurePass123!');
      return env.mockResponse(200, {
        success: true,
        message: 'Password updated successfully',
        data: freshUser,
      });
    });

    const updated = await env.AuthService.updatePassword({
      current_password: 'password',
      password: 'NewSecurePass123!',
      password_confirmation: 'NewSecurePass123!',
    });

    assert.strictEqual(updated.must_change_password, false);
    // Token must remain intact
    const token = await env.AuthService.getToken();
    assert.strictEqual(token, 'active-token-999', 'Token must remain valid after password change');

    // Storage updated
    const stored = await env.AuthService.getCurrentUser();
    assert.strictEqual(stored.must_change_password, false);

    // Push registration should now be invoked
    assert.strictEqual(env.getPushRegistrationCount(), 1, 'Push registration should run after forced state cleared');

    // Event emitted
    assert(changeEvent !== null);
    assert.strictEqual(changeEvent.type, 'change');
    assert.strictEqual(changeEvent.forced, false);

    const route = env.AuthService.resolveAuthRoute(true, stored);
    assert.strictEqual(route, 'Dashboard');

    console.log('PASS: 7. updatePassword with data payload clears forced flag and triggers push registration');
    passed++;
  } catch (err) {
    console.error('FAIL: 7. updatePassword with data payload:', err.message);
    failed++;
  }

  // Test 8: updatePassword with legacy response (NO data) falls back to GET /me safely
  try {
    const env = createAuthEnvironment();
    await env.fakeStorage.setItem('@auth_token', 'active-token-legacy');
    await env.fakeStorage.setItem('@auth_is_logged_in', 'true');
    await env.fakeStorage.setItem('@auth_user', JSON.stringify({
      id: 30,
      name: 'Staff Frank',
      email: 'frank@store.com',
      role: 'Staff',
      must_change_password: true,
    }));

    // First fetch: PUT /user/password returns legacy { success: true, message: '...' } (NO data)
    env.setNextFetchResponse((url, options) => {
      assert(url.includes('/user/password'));
      return env.mockResponse(200, {
        success: true,
        message: 'Password updated successfully',
      });
    });

    // Second fetch: GET /me returns fresh user with must_change_password: false
    env.setNextFetchResponse((url, options) => {
      assert(url.includes('/me'));
      return env.mockResponse(200, {
        success: true,
        data: {
          id: 30,
          name: 'Staff Frank',
          email: 'frank@store.com',
          role: 'Staff',
          must_change_password: false,
        },
      });
    });

    const updated = await env.AuthService.updatePassword({
      current_password: 'password',
      password: 'FrankNewPass456!',
      password_confirmation: 'FrankNewPass456!',
    });

    assert.strictEqual(updated.must_change_password, false);
    const stored = await env.AuthService.getCurrentUser();
    assert.strictEqual(stored.must_change_password, false);

    console.log('PASS: 8. updatePassword with legacy response refreshes GET /me and clears forced flag');
    passed++;
  } catch (err) {
    console.error('FAIL: 8. updatePassword legacy response fallback:', err.message);
    failed++;
  }

  // Test 9: Legacy response where GET /me fails does NOT silently clear forced flag
  try {
    const env = createAuthEnvironment();
    await env.fakeStorage.setItem('@auth_token', 'token-fail');
    await env.fakeStorage.setItem('@auth_is_logged_in', 'true');
    await env.fakeStorage.setItem('@auth_user', JSON.stringify({
      id: 35,
      name: 'Staff Grace',
      email: 'grace@store.com',
      role: 'Staff',
      must_change_password: true,
    }));

    assert.strictEqual(typeof env.AuthService.updatePassword, 'function', 'updatePassword must be a function');

    // First fetch: PUT /user/password returns legacy { success: true }
    env.setNextFetchResponse(() => env.mockResponse(200, { success: true, message: 'Updated' }));
    // Second fetch: GET /me fails
    env.setNextFetchResponse(() => { throw new Error('Network failure on /me'); });

    let caughtError = null;
    try {
      await env.AuthService.updatePassword({
        current_password: 'password',
        password: 'GraceNewPass789!',
        password_confirmation: 'GraceNewPass789!',
      });
    } catch (e) {
      caughtError = e;
    }
    assert(caughtError !== null, 'Should throw error when verification fails');
    assert(
      caughtError.message.includes('state verification could not be completed') ||
      caughtError.message.includes('Password updated on server'),
      `Expected verification failure error message, got: ${caughtError.message}`
    );

    // Stored user must STILL be forced
    const stored = await env.AuthService.getCurrentUser();
    assert.strictEqual(stored.must_change_password, true, 'Forced flag MUST NOT be cleared on failure');

    console.log('PASS: 9. Legacy response where /me fails preserves forced flag and throws error');
    passed++;
  } catch (err) {
    console.error('FAIL: 9. Legacy response failure:', err.message);
    failed++;
  }

  // --- App & Navigation Host Integration Tests (Tests 10 - 15) ---

  // Test 10: App startup with cached session where GET /me returns 401 clears storage and renders ONLY Login
  try {
    const env = createAuthEnvironment();
    await env.fakeStorage.setItem('@auth_token', 'revoked-token');
    await env.fakeStorage.setItem('@auth_is_logged_in', 'true');
    await env.fakeStorage.setItem('@auth_user', JSON.stringify({
      id: 40,
      name: 'Cashier Dan',
      email: 'dan@store.com',
      role: 'Cashier',
      must_change_password: false,
    }));

    // Server returns 401 on startup GET /me
    env.setNextFetchResponse(() => env.mockResponse(401, { message: 'Unauthenticated.' }, false));

    const runner = env.mountApp();
    await runner.flushAsync();

    // Storage must be cleared
    assert.strictEqual(await env.fakeStorage.getItem('@auth_token'), null, 'Token must be cleared after 401');
    assert.strictEqual(await env.fakeStorage.getItem('@auth_is_logged_in'), null, 'is_logged_in must be cleared after 401');

    // Navigator must genuinely register ONLY Login
    const screens = runner.getRegisteredScreens();
    assert.deepStrictEqual(screens, ['Login'], `Expected only ['Login'], got ${JSON.stringify(screens)}`);
    assert.strictEqual(screens.includes('Dashboard'), false, 'Dashboard must NOT be registered for unauthenticated user');

    const initialRoute = runner.getInitialRouteName();
    assert.strictEqual(initialRoute, 'Login', 'Initial route must be Login after startup 401');

    runner.unmount();
    console.log('PASS: 10. App startup session handling: 401 on GET /me clears storage and renders ONLY Login screen');
    passed++;
  } catch (err) {
    console.error('FAIL: 10. App startup 401 handling:', err.message);
    failed++;
  }

  // Test 11: App responds to forced login by genuinely excluding business screens
  try {
    const env = createAuthEnvironment();
    // Initially unauthenticated
    const runner = env.mountApp();
    await runner.flushAsync();

    assert.deepStrictEqual(runner.getRegisteredScreens(), ['Login']);

    // Forced login
    const forcedUser = {
      id: 42,
      name: 'Manager Helen',
      email: 'helen@store.com',
      role: 'Manager',
      must_change_password: true,
    };
    env.setNextFetchResponse((url) => {
      assert(url.includes('/login'));
      return env.mockResponse(200, {
        success: true,
        data: { user: forcedUser, token: 'tok-forced-42' },
      });
    });

    await env.AuthService.login({ email: 'helen@store.com', password: 'password' });
    await runner.flushAsync();

    const screens = runner.getRegisteredScreens();
    assert.deepStrictEqual(screens, ['ChangePassword'], `Expected only ['ChangePassword'], got ${JSON.stringify(screens)}`);
    assert.strictEqual(screens.includes('Dashboard'), false, 'Business screen Dashboard must NOT be registered while forced');
    assert.strictEqual(screens.includes('POS'), false, 'Business screen POS must NOT be registered while forced');
    assert.strictEqual(screens.includes('Products'), false, 'Business screen Products must NOT be registered while forced');
    assert.strictEqual(screens.includes('Settings'), false, 'Business screen Settings must NOT be registered while forced');

    const initialRoute = runner.getInitialRouteName();
    assert.strictEqual(initialRoute, 'ChangePassword');

    runner.unmount();
    console.log('PASS: 11. App responds to forced login: genuinely excludes business screens from route tree, renders ONLY ChangePassword');
    passed++;
  } catch (err) {
    console.error('FAIL: 11. App forced login screen exclusion:', err.message);
    failed++;
  }

  // Test 12: App responds to failed forced password change, retaining forced boundary
  try {
    const env = createAuthEnvironment();
    await env.fakeStorage.setItem('@auth_token', 'tok-forced-50');
    await env.fakeStorage.setItem('@auth_is_logged_in', 'true');
    await env.fakeStorage.setItem('@auth_user', JSON.stringify({
      id: 50,
      name: 'Staff Ian',
      email: 'ian@store.com',
      role: 'Staff',
      must_change_password: true,
    }));

    // Startup GET /me succeeds, confirming forced
    env.setNextFetchResponse(() => env.mockResponse(200, {
      success: true,
      data: { id: 50, name: 'Staff Ian', email: 'ian@store.com', role: 'Staff', must_change_password: true },
    }));

    const runner = env.mountApp();
    await runner.flushAsync();

    assert.deepStrictEqual(runner.getRegisteredScreens(), ['ChangePassword']);

    // Failed password update (e.g. 422 default password rejection)
    env.setNextFetchResponse(() => env.mockResponse(422, {
      success: false,
      errors: { password: ['The new password cannot be the temporary default password.'] },
    }, false));

    try {
      await env.AuthService.updatePassword({
        current_password: 'password',
        password: 'password',
        password_confirmation: 'password',
      });
    } catch {}

    await runner.flushAsync();

    const screens = runner.getRegisteredScreens();
    assert.deepStrictEqual(screens, ['ChangePassword'], 'Must stay restricted to ChangePassword after failed update');
    assert.strictEqual(screens.includes('Products'), false, 'Products screen must remain unregistered');

    runner.unmount();
    console.log('PASS: 12. App responds to failed forced password change: preserves forced boundary and keeps business screens excluded');
    passed++;
  } catch (err) {
    console.error('FAIL: 12. App failed change boundary retention:', err.message);
    failed++;
  }

  // Test 13: App responds to successful forced password change, transitioning to role home
  try {
    const env = createAuthEnvironment();
    await env.fakeStorage.setItem('@auth_token', 'tok-forced-60');
    await env.fakeStorage.setItem('@auth_is_logged_in', 'true');
    await env.fakeStorage.setItem('@auth_user', JSON.stringify({
      id: 60,
      name: 'Manager Julia',
      email: 'julia@store.com',
      role: 'Manager',
      must_change_password: true,
    }));

    env.setNextFetchResponse(() => env.mockResponse(200, {
      success: true,
      data: { id: 60, name: 'Manager Julia', email: 'julia@store.com', role: 'Manager', must_change_password: true },
    }));

    const runner = env.mountApp();
    await runner.flushAsync();
    assert.deepStrictEqual(runner.getRegisteredScreens(), ['ChangePassword']);

    // Successful update
    const freshUser = { id: 60, name: 'Manager Julia', email: 'julia@store.com', role: 'Manager', must_change_password: false };
    env.setNextFetchResponse(() => env.mockResponse(200, {
      success: true,
      message: 'Password updated',
      data: freshUser,
    }));

    await env.AuthService.updatePassword({
      current_password: 'password',
      password: 'JuliaSecurePass456!',
      password_confirmation: 'JuliaSecurePass456!',
    });

    await runner.flushAsync();

    const screens = runner.getRegisteredScreens();
    assert(screens.includes('Dashboard'), 'Dashboard must be registered after forced change resolved');
    assert(screens.includes('Settings'), 'Settings must be registered after forced change resolved');
    assert.strictEqual(screens.includes('ChangePassword'), false, 'ChangePassword must no longer be registered');

    const initialRoute = runner.getInitialRouteName();
    assert.strictEqual(initialRoute, 'Dashboard', 'Initial route for Manager must be Dashboard');

    runner.unmount();
    console.log('PASS: 13. App responds to successful forced password change: transitions to authenticated business screens with role-based initial route');
    passed++;
  } catch (err) {
    console.error('FAIL: 13. App successful change transition:', err.message);
    failed++;
  }

  // Test 14: App responds to 401 / logout while active, rendering ONLY Login
  try {
    const env = createAuthEnvironment();
    await env.fakeStorage.setItem('@auth_token', 'tok-active-70');
    await env.fakeStorage.setItem('@auth_is_logged_in', 'true');
    await env.fakeStorage.setItem('@auth_user', JSON.stringify({
      id: 70,
      name: 'Cashier Ken',
      email: 'ken@store.com',
      role: 'Cashier',
      must_change_password: false,
    }));

    env.setNextFetchResponse(() => env.mockResponse(200, {
      success: true,
      data: { id: 70, name: 'Cashier Ken', email: 'ken@store.com', role: 'Cashier', must_change_password: false },
    }));

    const runner = env.mountApp();
    await runner.flushAsync();
    assert(runner.getRegisteredScreens().includes('Dashboard'));

    // 401 on subsequent business API request
    env.setNextFetchResponse(() => env.mockResponse(401, { message: 'Unauthenticated.' }, false));

    try {
      await env.AuthService.apiRequest('/products', 'GET');
    } catch {}

    await runner.flushAsync();

    const screens = runner.getRegisteredScreens();
    assert.deepStrictEqual(screens, ['Login'], `Expected only ['Login'], got ${JSON.stringify(screens)}`);
    assert.strictEqual(screens.includes('Dashboard'), false, 'Business screens must be torn down on 401');

    runner.unmount();
    console.log('PASS: 14. App responds to 401 / logout while active: tears down authenticated tree and renders ONLY Login screen');
    passed++;
  } catch (err) {
    console.error('FAIL: 14. App active 401 handling:', err.message);
    failed++;
  }

  // Test 15: App voluntary Settings password change: retains Settings screen without dispatching global reset to Dashboard
  try {
    const env = createAuthEnvironment();
    await env.fakeStorage.setItem('@auth_token', 'tok-active-80');
    await env.fakeStorage.setItem('@auth_is_logged_in', 'true');
    await env.fakeStorage.setItem('@auth_user', JSON.stringify({
      id: 80,
      name: 'Manager Laura',
      email: 'laura@store.com',
      role: 'Manager',
      must_change_password: false,
    }));

    env.setNextFetchResponse(() => env.mockResponse(200, {
      success: true,
      data: { id: 80, name: 'Manager Laura', email: 'laura@store.com', role: 'Manager', must_change_password: false },
    }));

    const runner = env.mountApp();
    await runner.flushAsync();
    assert(runner.getRegisteredScreens().includes('Settings'));

    // Clear reset log before voluntary change
    env.resetLog.length = 0;
    runner.resetLog.length = 0;

    // Voluntary password update from Settings
    env.setNextFetchResponse(() => env.mockResponse(200, {
      success: true,
      data: { id: 80, name: 'Manager Laura', email: 'laura@store.com', role: 'Manager', must_change_password: false },
    }));

    await env.AuthService.updatePassword({
      current_password: 'currentpassword',
      password: 'LauraVoluntaryNew123!',
      password_confirmation: 'LauraVoluntaryNew123!',
    });

    await runner.flushAsync();

    // Business screens must still be registered
    const screens = runner.getRegisteredScreens();
    assert(screens.includes('Settings'), 'Settings must remain registered');
    assert(screens.includes('Dashboard'), 'Dashboard must remain registered');

    // CRITICAL: Voluntary change must NOT dispatch navigation reset ejecting user to Dashboard
    assert.strictEqual(
      env.resetLog.length,
      0,
      `Voluntary password change must NOT dispatch reset to Dashboard, but dispatched: ${JSON.stringify(env.resetLog)}`
    );

    runner.unmount();
    console.log('PASS: 15. App voluntary Settings password change: retains Settings screen without dispatching global reset to Dashboard');
    passed++;
  } catch (err) {
    console.error('FAIL: 15. App voluntary Settings change:', err.message);
    failed++;
  }

  console.log(`\n--- Test Summary: ${passed} passed, ${failed} failed ---`);
  return { passed, failed };
}

runTests().then(({ failed }) => {
  if (failed > 0) {
    process.exit(1);
  }
  process.exit(0);
});
