"""Read-only Windows Configuration Manager device notifications.

The callback only wakes discovery; enumeration and all application work run on
its ordinary worker. Failure to subscribe is reported to the caller so it can
fall back to polling.
"""
import ctypes
import os


class DeviceNotifications:
    def __init__(self, wake):
        self._wake = wake
        self._handle = ctypes.c_void_p()
        self._callback = None
        self._cm = None

    def start(self):
        if os.name != 'nt':
            return False
        from ctypes import wintypes
        try:
            cm = ctypes.WinDLL('cfgmgr32', use_last_error=True)
            # CM_NOTIFY_FILTER union's largest member is WCHAR[200].
            class Filter(ctypes.Structure):
                _fields_ = [('cbSize', wintypes.DWORD), ('Flags', wintypes.DWORD),
                            ('FilterType', wintypes.DWORD), ('Reserved', wintypes.DWORD),
                            ('Data', wintypes.WCHAR * 200)]
            callback_type = ctypes.WINFUNCTYPE(wintypes.DWORD, ctypes.c_void_p,
                                               ctypes.c_void_p, wintypes.DWORD,
                                               ctypes.c_void_p, wintypes.DWORD)
            def callback(_handle, _context, _action, _event_data, _size):
                try:
                    self._wake()
                except Exception:
                    pass
                return 0
            self._callback = callback_type(callback)
            register = cm.CM_Register_Notification
            register.argtypes = [ctypes.POINTER(Filter), ctypes.c_void_p, callback_type,
                                 ctypes.POINTER(ctypes.c_void_p)]
            register.restype = wintypes.DWORD
            unregister = cm.CM_Unregister_Notification
            unregister.argtypes = [ctypes.c_void_p]
            unregister.restype = wintypes.DWORD
            device_filter = Filter()
            device_filter.cbSize = ctypes.sizeof(device_filter)
            device_filter.Flags = 0x00000002  # CM_NOTIFY_FILTER_FLAG_ALL_DEVICE_INSTANCES
            device_filter.FilterType = 2  # CM_NOTIFY_FILTER_TYPE_DEVICEINSTANCE
            if register(ctypes.byref(device_filter), None, self._callback, ctypes.byref(self._handle)):
                self._callback = None
                return False
            self._cm = cm
            return True
        except (OSError, AttributeError, ValueError):
            self._callback = None
            return False

    def close(self):
        if self._cm is not None and self._handle.value:
            self._cm.CM_Unregister_Notification(self._handle)
        self._handle = ctypes.c_void_p()
        self._cm = None
        self._callback = None
