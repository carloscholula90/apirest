-- Saldo anterior: la referencia lleva el servicio en sus tres primeros digitos.
-- Antes: 00000500 (servicios 4 y 49). Despues: 00400500 y 04900500.
-- Con 000 el reparto del pago (EstadoCuentaController::consultarSaldosPorServicio)
-- no encuentra el servicio y se salta el saldo anterior aunque sea el primero
-- en ordenCobroServicio.
--
-- Correr en siaweb_pruebas. Paso 1 cambia los datos; paso 2 cambia los
-- procedimientos del cierre de periodo para que los saldos nuevos ya salgan asi.
-- El UPDATE dispara trg_update_edocta (bitacora): un registro por renglon.

-- ---------------------------------------------------------------------------
-- 0. Revision previa (esperado en pruebas al 14/12/2026: 4 -> 3,863; 49 -> 6,256)
-- ---------------------------------------------------------------------------
SELECT idServicio, tipomovto, COUNT(*) AS renglones
FROM edocta
WHERE referencia = '00000500' AND idServicio IN (4, 49)
GROUP BY idServicio, tipomovto;

-- ---------------------------------------------------------------------------
-- 1. Datos
-- ---------------------------------------------------------------------------
-- Respaldo de las llaves y la referencia original, por si hay que regresar
CREATE TABLE edocta_respaldo_ref_saldo_anterior AS
SELECT uid, secuencia, idServicio, consecutivo, idPeriodo, tipomovto, referencia
FROM edocta
WHERE referencia = '00000500' AND idServicio IN (4, 49);

START TRANSACTION;

UPDATE edocta
SET referencia = CONCAT(LPAD(idServicio, 3, '0'), SUBSTRING(referencia, 4))
WHERE referencia = '00000500' AND idServicio IN (4, 49);

-- Debe dar 00400500 / 04900500 con los mismos conteos del paso 0, y 0 con 00000500
SELECT idServicio, referencia, COUNT(*) AS renglones
FROM edocta
WHERE idServicio IN (4, 49) AND referencia IN ('00000500', '00400500', '04900500')
GROUP BY idServicio, referencia;

COMMIT;
-- Si algo no cuadra, en lugar de COMMIT: ROLLBACK;

-- Para regresar despues del COMMIT:
-- UPDATE edocta e
-- JOIN edocta_respaldo_ref_saldo_anterior r
--   ON r.uid = e.uid AND r.secuencia = e.secuencia AND r.idServicio = e.idServicio
--  AND r.consecutivo = e.consecutivo AND r.idPeriodo = e.idPeriodo AND r.tipomovto = e.tipomovto
-- SET e.referencia = r.referencia;

-- ---------------------------------------------------------------------------
-- 2. Procedimientos del cierre de periodo
--    Unico cambio: '00000500' / LPAD('500',8,0) -> CONCAT(LPAD(srvTraspaso,3,'0'),'00500')
--    Se crean con el usuario que los corre (antes DEFINER siaweb_dev@%).
-- ---------------------------------------------------------------------------
DELIMITER $$

DROP PROCEDURE IF EXISTS CierrePeriodoEdoCta1$$
CREATE PROCEDURE `CierrePeriodoEdoCta1`(IN NIVEL INT,
    IN PERIODO INT)
    SQL SECURITY INVOKER
BEGIN
   DECLARE done INT DEFAULT FALSE;
   DECLARE srvTraspaso int;
   DECLARE ID INT;
   DECLARE SEQ INT;
   DECLARE DEBE DECIMAL(10,2);
   DECLARE cierre INT;

   DECLARE cur CURSOR FOR
       SELECT
          c.uid,
          c.secuencia,
          consultaSaldo(c.uid,a.matricula,c.idPeriodo) saldo
        FROM
            ciclos c
        INNER JOIN alumno a on a.uid = c.uid and a.secuencia = c.secuencia
        WHERE
          c.idNivel = NIVEL
          AND c.idPeriodo = PERIODO;

    DECLARE CONTINUE HANDLER FOR NOT FOUND SET done = TRUE;

    SELECT cerrado into cierre from periodo where idNivel = NIVEL and idPeriodo = PERIODO;
    fin: BEGIN
        if cierre = 1 THEN
            leave fin;
        END IF;

       update periodo set cerrado = 1 where idNivel = NIVEL and idPeriodo = PERIODO;

       select idServicioTraspasoSaldos1 into srvTraspaso from configuracionTesoreria where idNivel = NIVEL;

        -- Abrir cursor
        OPEN cur;

        read_loop: LOOP
            FETCH cur INTO ID,SEQ,DEBE;

            IF done THEN
                LEAVE read_loop;
            END IF;

            -- GENERAMOS EL CIERRE DE SALDO Y PASAMOS A CERO EN EL ESTADO DE CUENTA
            if not EXISTS (select 1 from edocta where uid = ID and secuencia = SEQ and idServicio = srvTraspaso and idPeriodo = PERIODO AND tipomovto = 'A') then
              insert into DatosError (orden,causa)  values(1,CONCAT(ID,SEQ,srvTraspaso));
              INSERT INTO edocta (uid,secuencia,idServicio,consecutivo,importe,fechaMovto,referencia,idPeriodo,tipomovto)
              SELECT ID,SEQ,srvTraspaso,IFNULL(MAX(consecutivo), 0) + 1, DEBE, NOW(), CONCAT(LPAD(srvTraspaso,3,'0'),'00500'),PERIODO, 'A' FROM edocta  WHERE uid = ID AND secuencia = SEQ;
            END IF;

             -- GENERAMOS EL SALDO PENDIENTE COMO TRASPASO DE SALDO INICIAL
            if not EXISTS (select 1 from edocta where uid = ID and secuencia = SEQ and idServicio = srvTraspaso and idPeriodo = (PERIODO+1) AND tipomovto = 'C') then
               insert into DatosError (orden,causa)  values(1,CONCAT(ID,SEQ,srvTraspaso));
              INSERT INTO edocta (uid,secuencia,idServicio,consecutivo,importe,fechaMovto,referencia,idPeriodo,tipomovto,fechaVencimiento,parcialidad)
              SELECT ID,SEQ,srvTraspaso,IFNULL(MAX(consecutivo), 0) + 1, DEBE, NOW(), CONCAT(LPAD(srvTraspaso,3,'0'),'00500'),PERIODO+1, 'C',(NOW() - INTERVAL 1 DAY),999 FROM edocta  WHERE uid = ID AND secuencia = SEQ and idPeriodo = (PERIODO+1);
            end if;

            if not EXISTS (select 1 from bloqueoPersonas where uid = ID and secuencia = seq and idBloqueo = 1) then
                insert into bloqueoPersonas (uid,secuencia,idBloqueo,BloqueoActivo,fechaBloqueo,descripcion) values (ID,SEQ,1,1,NOW(),'Traspaso de saldo');
            end if;
        END LOOP;

    CLOSE cur;
    call CierrePeriodoEdoCta2(NIVEL,PERIODO);
    update periodo set activo = 0, inscripciones = 0 where idNivel = NIVEL and idPeriodo = PERIODO;
    update periodo set activo = 1, inscripciones = 1 where idNivel = NIVEL and idPeriodo = PERIODO+1;

    end; -- de validación de ciclo
END$$

DROP PROCEDURE IF EXISTS CierrePeriodoEdoCta2$$
CREATE PROCEDURE `CierrePeriodoEdoCta2`(IN NIVEL INT,
    IN PERIODO INT)
    SQL SECURITY INVOKER
BEGIN
   DECLARE done INT DEFAULT FALSE;
   DECLARE srvTraspaso int;
   DECLARE ID INT;
   DECLARE SEQ INT;
   DECLARE DEBE DECIMAL(10,2);

   DECLARE cur CURSOR FOR
       SELECT
          c.uid,
          c.secuencia,
          consultaSaldo2(c.uid,a.matricula,c.idPeriodo) saldo
        FROM
          ciclos c
        INNER JOIN alumno a on a.uid = c.uid and a.secuencia = c.secuencia
        WHERE
          c.idNivel = NIVEL
          AND c.idPeriodo = PERIODO;

    DECLARE CONTINUE HANDLER FOR NOT FOUND SET done = TRUE;

   select idServicioTraspasoSaldos2 into srvTraspaso from configuracionTesoreria where idNivel = NIVEL;

    -- Abrir cursor
    OPEN cur;

    read_loop: LOOP
        FETCH cur INTO ID,SEQ,DEBE;

        IF done THEN
            LEAVE read_loop;
        END IF;

        -- SELECT ID,SEQ,PERIODO,DEBE;

        if DEBE < 0 then
            if not EXISTS (select 1 from edocta where uid = ID and secuencia = SEQ and idServicio = srvTraspaso and idPeriodo = PERIODO AND tipomovto = 'C') then
              INSERT INTO edocta (uid,secuencia,idServicio,consecutivo,importe,fechaMovto,referencia,idPeriodo,tipomovto)
              SELECT ID,SEQ,srvTraspaso,IFNULL(MAX(consecutivo), 0) + 1, (DEBE * -1), NOW(), CONCAT(LPAD(srvTraspaso,3,'0'),'00500'),PERIODO, 'C' FROM edocta  WHERE uid = ID AND secuencia = SEQ;
            end if;

            if not EXISTS (select 1 from edocta where uid = ID and secuencia = SEQ and idServicio = srvTraspaso and idPeriodo = (PERIODO+1) AND tipomovto = 'A') then
              INSERT INTO edocta (uid,secuencia,idServicio,consecutivo,importe,fechaMovto,referencia,idPeriodo,tipomovto,fechaVencimiento)
              SELECT ID,SEQ,srvTraspaso,IFNULL(MAX(consecutivo), 0) + 1, (DEBE * -1), NOW(), CONCAT(LPAD(srvTraspaso,3,'0'),'00500'),PERIODO+1, 'A',(NOW() - INTERVAL 1 DAY) FROM edocta  WHERE uid = ID AND secuencia = SEQ;
            end if;
        else
        -- GENERAMOS EL CIERRE DE SALDO Y PASAMOS A CERO EN EL ESTADO DE CUENTA
            if not EXISTS (select 1 from edocta where uid = ID and secuencia = SEQ and idServicio = srvTraspaso and idPeriodo = PERIODO AND tipomovto = 'A') then
              INSERT INTO edocta (uid,secuencia,idServicio,consecutivo,importe,fechaMovto,referencia,idPeriodo,tipomovto)
              SELECT ID,SEQ,srvTraspaso,IFNULL(MAX(consecutivo), 0) + 1, DEBE, NOW(), CONCAT(LPAD(srvTraspaso,3,'0'),'00500'),PERIODO, 'A' FROM edocta  WHERE uid = ID AND secuencia = SEQ;
            end if;
             -- GENERAMOS EL SALDO PENDIENTE COMO TRASPASO DE SALDO INICIAL
            if not EXISTS (select 1 from edocta where uid = ID and secuencia = SEQ and idServicio = srvTraspaso and idPeriodo = (PERIODO+1) AND tipomovto = 'C') then
              INSERT INTO edocta (uid,secuencia,idServicio,consecutivo,importe,fechaMovto,referencia,idPeriodo,tipomovto,fechaVencimiento)
              SELECT ID,SEQ,srvTraspaso,IFNULL(MAX(consecutivo), 0) + 1, DEBE, NOW(), CONCAT(LPAD(srvTraspaso,3,'0'),'00500'),PERIODO+1, 'C',(NOW() - INTERVAL 1 DAY) FROM edocta  WHERE uid = ID AND secuencia = SEQ;
            end if;
         end if;
    END LOOP;

    CLOSE cur;
END$$

DELIMITER ;
