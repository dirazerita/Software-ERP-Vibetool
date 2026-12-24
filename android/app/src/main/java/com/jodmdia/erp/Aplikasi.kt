package com.jodmdia.erp

import android.app.Application
import com.jodmdia.erp.data.Gudang

class Aplikasi : Application() {
    val gudang: Gudang by lazy { Gudang(this) }
}
